<?php

namespace App\Services\Ledger;

use App\Models\GlProject;
use App\Models\MicroLoan;
use App\Services\Loans\InstalmentFunds;
use App\Services\Treasury\CashBook;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The balances in one page (finance request of 2026-11-30): each project's balance, the micro-loan instalments still
 * owed to each donor, each instalment fund, and the money in the banks, the transfer company and the cities' safes.
 * From approved vouchers only, as the other balances.
 */
class BalancesOverview
{
    public function __construct(
        private readonly CashBook $book,
        private readonly InstalmentFunds $funds,
    ) {}

    /**
     * Each project's balance: what it received (income) less what it spent (expenses), with what the net assets
     * accounts hold for it, in dollars and in the donor's currency. General accounts first.
     *
     * @param  list<string>|null  $only  the project codes the person may see, or null for all
     * @return list<array{code: string, name: string, donor: string, general: bool, currency: string, income: string, expenses: string, balance: string, balance_donor: string}>
     */
    public function projects(CarbonImmutable $asAt, ?array $only): array
    {
        $sums = DB::table('gl_voucher_lines as l')
            ->join('gl_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->join('gl_accounts as a', 'a.code', '=', 'l.account_code')
            ->where('v.status', 'approved')
            ->whereNull('v.deleted_at')
            ->where('v.date', '<=', $asAt->toDateString())
            ->whereNotNull('l.project_code')
            ->when($only !== null, fn ($query) => $query->whereIn('l.project_code', $only))
            ->groupBy('l.project_code')
            ->selectRaw(
                'l.project_code as code, '
                ."sum(case when a.class = 'income' then l.credit_usd - l.debit_usd else 0 end) as income, "
                ."sum(case when a.class = 'expenses' then l.debit_usd - l.credit_usd else 0 end) as expenses, "
                ."sum(case when a.class in ('income', 'expenses', 'net_assets') then l.credit_usd - l.debit_usd else 0 end) as balance, "
                ."sum(case when a.class in ('income', 'expenses', 'net_assets') then coalesce(l.credit_donor, 0) - coalesce(l.debit_donor, 0) else 0 end) as balance_donor"
            )
            ->get()
            ->keyBy('code');

        $projects = GlProject::query()
            ->whereIn('code', $sums->keys()->all())
            ->orderByDesc('is_general_account')->orderBy('code')
            ->get();

        return $projects->map(function (GlProject $project) use ($sums): array {
            $row = $sums[$project->code];

            return [
                'code' => $project->code,
                'name' => (string) $project->name,
                'donor' => (string) $project->donor,
                'general' => (bool) $project->is_general_account,
                'currency' => (string) ($project->donor_currency ?: Currencies::BASE),
                'income' => $this->money($row->income),
                'expenses' => $this->money($row->expenses),
                'balance' => $this->money($row->balance),
                'balance_donor' => $this->money($row->balance_donor),
            ];
        })->filter(fn (array $row): bool => bccomp($row['income'], '0', 2) !== 0 || bccomp($row['expenses'], '0', 2) !== 0 || bccomp($row['balance'], '0', 2) !== 0)
            ->values()->all();
    }

    /**
     * The micro-loan instalments still owed, by donor (the loan's funder): how many loans, in pounds and in dollars.
     *
     * @return list<array{donor: string, loans: int, owed_syp: string, owed_usd: string}>
     */
    public function instalmentsByDonor(): array
    {
        if (! Schema::hasTable('gl_micro_loans')) {
            return [];
        }

        $donors = [];

        foreach (MicroLoan::query()->with(['instalments', 'project'])->get() as $loan) {
            $owed = $loan->owed();
            if (bccomp($owed, '0', 2) <= 0) {
                continue;
            }

            $donor = (string) ($loan->funder ?? $loan->project?->donor);
            $donor = $donor !== '' ? $donor : '—';
            $donors[$donor] ??= ['donor' => $donor, 'loans' => 0, 'owed_syp' => Money::zero(), 'owed_usd' => Money::zero()];
            $donors[$donor]['loans']++;
            $column = $loan->currency === InstalmentFunds::POUNDS ? 'owed_syp' : 'owed_usd';
            $donors[$donor][$column] = bcadd($donors[$donor][$column], $owed, 2);
        }

        ksort($donors);

        return array_values($donors);
    }

    /**
     * Each instalment fund (the repayments a donor's loans brought back, by city).
     *
     * @return list<array{funder: string, city: string, syp: string, usd: string, owed_syp: string, owed_usd: string, fixed_syp: string, fixed_usd: string, value_usd: string|null}>
     */
    public function funds(CarbonImmutable $asAt): array
    {
        return Schema::hasTable('gl_micro_loans') && Schema::hasTable('gl_fund_exchanges') ? $this->funds->balances($asAt) : [];
    }

    /**
     * The money in the banks, the transfer company and each city's safes and tills.
     *
     * @return array{groups: list<array{key: string, rows: list<array{code: string, name: string, currency: string, orig: string, usd: string, value: string|null, pending: string}>, value: string}>, total_usd: string, total_value: string, missing_rates: list<string>}
     */
    public function cash(CarbonImmutable $asAt): array
    {
        return $this->book->position($asAt);
    }

    /** @return numeric-string */
    private function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
