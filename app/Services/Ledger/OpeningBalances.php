<?php

namespace App\Services\Ledger;

use App\Enums\AccountClass;
use App\Enums\AccountLevel;
use App\Enums\FundSource;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\GlAccount;
use App\Models\GlCity;
use App\Models\GlProject;
use App\Models\Voucher;
use App\Services\Treasury\MonthlyRates;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Opening balances (F-05, decision R5-2): one opening voucher (OPN) per city when work starts on the program.
 *
 * Each row is an entry between two accounts (finance decision of 2026-12-01): the account debited, the account credited,
 * the amount, and the project when there is one. Cash with the transfer company needs no project; the donors' funding
 * (3201) with a cash or transfer account goes with its project. The net assets accounts can be chosen as the other side:
 * 3101 (general fund) takes the city's general account when no project is given, 3201 (restricted funds) needs a project
 * with donor restrictions. Each row balances, so the voucher always does.
 *
 * It never posts and never throws on bad input: it reports problems and returns no draft.
 */
class OpeningBalances
{
    public const UNRESTRICTED_ACCOUNT = '3101';

    public const RESTRICTED_ACCOUNT = '3201';

    public const SUSPENSE_ACCOUNT = '3901';

    public function __construct(private readonly Currencies $currencies) {}

    /**
     * @param  list<array{debit?: string, credit?: string, project?: string, amount?: string, rate?: string, contact?: string, center?: string}>  $rows
     */
    public function build(string $city, string $date, array $rows, int $preparedBy): BuiltOpening
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (! $day instanceof CarbonImmutable || $day->format('Y-m-d') !== $date) {
            return $this->failed(__('ledger.builder.bad_date'));
        }

        if (trim($city) === '') {
            return $this->failed(__('ledger.opening.bad_city'));
        }

        $existing = $this->existing($city);
        if ($existing !== null) {
            return $this->failed(__('ledger.opening.already', ['city' => $city, 'voucher' => $existing->id]));
        }

        $filled = array_values(array_filter($rows, fn (array $row) => trim($row['debit'] ?? '') !== '' || trim($row['credit'] ?? '') !== '' || trim($row['amount'] ?? '') !== ''));
        if ($filled === []) {
            return $this->failed(__('ledger.opening.no_rows'));
        }

        $accounts = GlAccount::query()->whereIn('code', [...array_column($filled, 'debit'), ...array_column($filled, 'credit')])->get()->keyBy('code');
        $projects = GlProject::query()->whereIn('code', array_column($filled, 'project'))->get()->keyBy('code');

        $problems = [];
        $lines = [];
        $netAssets = ['unrestricted' => Money::zero(), 'restricted' => Money::zero(), 'unknown' => Money::zero()];

        foreach ($filled as $index => $row) {
            $n = $index + 1;
            $debit = $accounts->get(trim($row['debit'] ?? ''));
            $credit = $accounts->get(trim($row['credit'] ?? ''));

            $wrong = false;
            foreach (['debit' => $debit, 'credit' => $credit] as $side => $account) {
                $problem = $this->accountProblem($account, trim($row[$side] ?? ''), $city, $n);
                if ($problem !== null) {
                    $problems[] = $problem;
                    $wrong = true;
                }
            }
            if ($wrong) {
                continue;
            }

            if ($debit->code === $credit->code) {
                $problems[] = __('ledger.opening.same_account', ['line' => $n]);

                continue;
            }

            $project = $this->owner($row, $debit, $credit, $projects, $city, $n, $problems);
            if ($project === false) {
                continue;
            }

            $amount = $this->amount($row['amount'] ?? '');
            if ($amount === null || bccomp($amount, '0', 2) <= 0) {
                $problems[] = __('ledger.opening.bad_amount', ['line' => $n]);

                continue;
            }

            $fixed = array_values(array_unique(array_filter([$this->fixedCurrency($debit), $this->fixedCurrency($credit)])));
            if (count($fixed) > 1) {
                $problems[] = __('ledger.opening.two_currencies', ['line' => $n, 'debit' => $debit->code, 'credit' => $credit->code]);

                continue;
            }

            $currency = $fixed[0] ?? Currencies::BASE;
            $rate = '1.000000';
            $usd = $amount;
            if ($currency !== Currencies::BASE) {
                // An empty rate takes the month's rate of the opening date.
                $rate = trim($row['rate'] ?? '') === '' ? $this->monthlyRate($currency, $day) : $this->rate($row['rate'] ?? '');
                if ($rate === null) {
                    $problems[] = __('ledger.opening.bad_rate', ['line' => $n, 'currency' => $currency]);

                    continue;
                }
                $usd = $this->currencies->toUsd($currency, $amount, $rate);
            }

            $lines[] = $this->line($debit->code, $currency, true, $amount, $rate, $usd, $project, $city, $row);
            $lines[] = $this->line($credit->code, $currency, false, $amount, $rate, $usd, $project, $city, $row);

            foreach ([[$debit, '-1'], [$credit, '1']] as [$account, $sign]) {
                if ($account->class === AccountClass::NetAssets) {
                    $part = $account->code === self::RESTRICTED_ACCOUNT ? 'restricted' : 'unrestricted';
                    $netAssets[$part] = bcadd($netAssets[$part], bcmul($usd, $sign, 2), 2);
                }
            }
        }

        if ($problems !== []) {
            return new BuiltOpening(null, $problems);
        }

        $draft = new VoucherDraft(
            type: VoucherType::Opening, date: $day, preparedBy: $preparedBy, lines: $lines,
            description: __('ledger.opening.description', ['city' => $city]),
        );

        return new BuiltOpening($draft, [], $netAssets);
    }

    /** The general account that owns a city's money: the city's own, or else the one general account of no city. */
    public function generalAccount(string $city): ?GlProject
    {
        return GlProject::query()->where('is_general_account', true)->where('city', $city)->orderBy('code')->first()
            ?? GlProject::query()->where('is_general_account', true)->where(fn ($query) => $query->whereNull('city')->orWhere('city', ''))->orderBy('code')->first();
    }

    /** The city's opening voucher, pending or approved, when there is one: a city opens once. */
    public function existing(string $city): ?Voucher
    {
        return Voucher::query()
            ->where('type', VoucherType::Opening->value)
            ->whereIn('status', [VoucherStatus::PendingApproval->value, VoucherStatus::Approved->value])
            ->whereIn('id', DB::table('gl_voucher_lines')->where('city', $city)->select('voucher_id'))
            ->first();
    }

    /**
     * The cities that can be opened (finance report of 2026-11-27: the list was empty when no general account had a
     * city): those of the cities list, of the chart's cash accounts and of the general accounts.
     *
     * @return array<string, string> name => the name to show
     */
    public function cities(): array
    {
        $names = collect(Schema::hasTable('gl_cities') ? GlCity::query()->where('is_active', true)->pluck('name')->all() : [])
            ->merge(GlAccount::query()->whereNotNull('city')->where('city', '!=', '')->distinct()->pluck('city'))
            ->merge(GlProject::query()->where('is_general_account', true)->whereNotNull('city')->where('city', '!=', '')->distinct()->pluck('city'))
            ->map(fn ($name): string => (string) $name)->unique()->sort()->values();
        $known = Schema::hasTable('gl_cities') ? GlCity::query()->whereIn('name', $names->all())->get()->keyBy('name') : collect();

        return $names->mapWithKeys(function (string $name) use ($known): array {
            $city = $known->get($name);
            $label = $city instanceof GlCity ? $city->localizedName() : $name;

            if ($label === $name && Lang::has('ledger.treasury.cities.'.$name)) {
                $label = __('ledger.treasury.cities.'.$name);
            }

            return [$name => $label];
        })->all();
    }

    /**
     * The accounts an opening row can use in a city: its own and those of no city, among the assets, the liabilities and
     * the net assets (not 3901, which stays at zero).
     *
     * @return Collection<int, GlAccount>
     */
    public function accounts(string $city): Collection
    {
        return GlAccount::query()
            ->where('level', 'posting')->where('is_active', true)
            ->whereIn('class', [AccountClass::Assets->value, AccountClass::Liabilities->value, AccountClass::NetAssets->value])
            ->where('code', '!=', self::SUSPENSE_ACCOUNT)
            ->where(fn ($query) => $query->whereNull('city')->orWhere('city', '')->orWhere('city', $city))
            ->orderBy('code')->get();
    }

    /** What is wrong with one side's account, or null when it can be used. */
    private function accountProblem(?GlAccount $account, string $typed, string $city, int $n): ?string
    {
        if ($account === null || $account->level !== AccountLevel::Posting || ! $account->is_active || $account->code === self::SUSPENSE_ACCOUNT
            || ! in_array($account->class, [AccountClass::Assets, AccountClass::Liabilities, AccountClass::NetAssets], true)) {
            return __('ledger.opening.bad_account', ['line' => $n, 'account' => $typed !== '' ? $typed : '—']);
        }

        if ($account->city !== null && $account->city !== '' && $account->city !== $city) {
            return __('ledger.opening.other_city', ['line' => $n, 'account' => $account->code, 'city' => $account->city]);
        }

        return null;
    }

    /**
     * The row's project: the one typed, the city's general account for the general fund (3101) when none is typed, or
     * null when neither account needs one. False, with the problem added, when the row cannot be used.
     *
     * @param  array<string, string>  $row
     * @param  Collection<string, GlProject>  $projects
     * @param  list<string>  $problems
     */
    private function owner(array $row, GlAccount $debit, GlAccount $credit, Collection $projects, string $city, int $n, array &$problems): GlProject|false|null
    {
        $typed = trim($row['project'] ?? '');
        $codes = [$debit->code, $credit->code];

        if ($typed !== '') {
            $project = $projects->get($typed);
            if ($project === null) {
                $problems[] = __('ledger.opening.bad_project', ['line' => $n]);

                return false;
            }
        } elseif (in_array(self::UNRESTRICTED_ACCOUNT, $codes, true)) {
            $project = $this->generalAccount($city);
            if ($project === null) {
                $problems[] = __('ledger.opening.no_general_account', ['city' => $city]);

                return false;
            }
        } else {
            $project = null;
        }

        $needsProject = in_array('Project', (array) $debit->required_tags, true) || in_array('Project', (array) $credit->required_tags, true);
        if ($project === null && $needsProject) {
            $problems[] = __('ledger.opening.project_needed', ['line' => $n]);

            return false;
        }

        if (in_array(self::RESTRICTED_ACCOUNT, $codes, true) && $project?->restriction !== NetAssets::RESTRICTED) {
            $problems[] = __('ledger.opening.restricted_needs_project', ['line' => $n]);

            return false;
        }

        if (in_array(self::UNRESTRICTED_ACCOUNT, $codes, true) && $project?->restriction === NetAssets::RESTRICTED) {
            $problems[] = __('ledger.opening.general_fund_restricted', ['line' => $n, 'project' => $project->code]);

            return false;
        }

        return $project;
    }

    /** The one currency an account is kept in, or null when it takes any. */
    private function fixedCurrency(GlAccount $account): ?string
    {
        return $this->currencies->isActive((string) $account->currency) ? (string) $account->currency : null;
    }

    /** @param  array{contact?: string, center?: string}  $row */
    private function line(string $account, string $currency, bool $debit, string $amount, string $rate, string $usd, ?GlProject $project, string $city, array $row): LineDraft
    {
        $contact = trim($row['contact'] ?? '');
        $center = trim($row['center'] ?? '');
        $donorAmount = $usd;
        if ($project !== null && $project->donor_currency !== 'USD' && bccomp(Money::normalize($project->donor_rate, 6), '0', 6) > 0) {
            $donorAmount = Money::normalize(bcdiv($usd, Money::normalize($project->donor_rate, 6), 6));
        }

        return new LineDraft(
            accountCode: $account,
            currency: $currency,
            debit: $debit ? $amount : null,
            credit: $debit ? null : $amount,
            rate: $rate,
            debitUsd: $debit ? $usd : null,
            creditUsd: $debit ? null : $usd,
            projectCode: $project?->code,
            fundSource: $project === null ? null : ($project->is_general_account ? FundSource::Treasury : FundSource::DonorGrant),
            contact: $contact !== '' ? $contact : null,
            center: $center !== '' ? $center : null,
            donor: $project?->donor,
            city: $city,
            restriction: $project?->restriction,
            donorCurrency: $project?->donor_currency,
            debitDonor: $project !== null && $debit ? $donorAmount : null,
            creditDonor: $project !== null && ! $debit ? $donorAmount : null,
        );
    }

    private function failed(string $problem): BuiltOpening
    {
        return new BuiltOpening(null, [$problem]);
    }

    /** @return numeric-string|null */
    private function amount(string $text): ?string
    {
        try {
            return Money::normalize(str_replace([',', ' '], '', trim($text)));
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @return numeric-string|null the month's rate of a currency on a day, when there is one */
    public function monthlyRate(string $currency, CarbonImmutable $day): ?string
    {
        if (! Schema::hasTable('gl_monthly_rates')) {
            return null;
        }

        $rate = app(MonthlyRates::class)->forDay($currency, $day)['rate'] ?? null;

        return $rate !== null && bccomp(Money::normalize($rate, 6), '0', 6) > 0 ? Money::normalize($rate, 6) : null;
    }

    /** @return numeric-string|null */
    private function rate(string $text): ?string
    {
        try {
            $rate = Money::normalize(str_replace([',', ' '], '', trim($text)), 6);
        } catch (InvalidArgumentException) {
            return null;
        }

        return bccomp($rate, '0', 6) > 0 ? $rate : null;
    }
}
