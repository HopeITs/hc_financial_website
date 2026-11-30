<?php

namespace App\Services\Excel\Datasets;

use App\Enums\ContractRestriction;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Donor;
use App\Models\User;
use App\Services\Contracts\ContractProjectRows;
use App\Services\Excel\ExcelDataset;
use App\Services\Ledger\Currencies;
use App\Services\Projects\ProjectAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Agreements to and from Excel (finance request of 2026-11-30). One agreement per row, saved as a draft as the add
 * form saves it: an empty number takes the next one, a new number is kept, and the number of an agreement not yet
 * approved changes it (approved ones are fixed). Old agreements kept only for review are marked as archive. The
 * agreements' projects are an optional second sheet, under each agreement's number, or its title when it has none yet.
 */
class ContractsExcel extends ExcelDataset
{
    private const YES = ['1', 'yes', 'y', 'true', 'نعم'];

    private const NO = ['', '0', 'no', 'n', 'false', 'لا'];

    public function __construct(
        private readonly ProjectAccess $access,
        private readonly Currencies $currencies,
        private readonly ContractProjectRows $projectRows,
    ) {}

    public function screen(): string
    {
        return 'contracts';
    }

    public function fileName(): string
    {
        return 'agreements';
    }

    public function columns(): array
    {
        return ['number', 'title', 'donor', 'donor_reference', 'currency', 'amount', 'fixed_rate', 'signed_on', 'starts_on', 'ends_on', 'restriction', 'archive'];
    }

    public function exportColumns(): array
    {
        return [...$this->columns(), 'status', 'approved'];
    }

    public function exportRows(array $context): iterable
    {
        foreach ($this->visible() as $contract) {
            yield [
                (string) $contract->number, (string) $contract->title, (string) $contract->donor?->code, (string) $contract->donor_reference, (string) $contract->currency,
                (float) $contract->amount, (float) $contract->fixed_rate, $contract->signed_on?->toDateString(), $contract->starts_on?->toDateString(),
                $contract->ends_on?->toDateString(), $contract->restriction->value, $contract->isArchive() ? 1 : 0, $contract->status->label(), $contract->isApproved() ? 1 : 0,
            ];
        }
    }

    public function exampleRows(array $context): array
    {
        $donor = Donor::query()->active()->orderBy('code')->value('code') ?? 'DONOR1';

        return [
            ['', 'Agreement title', $donor, 'REF-001', 'USD', 120000, 1, '2026-01-10', '2026-02-01', '2027-01-31', ContractRestriction::Restricted->value, 0],
            ['', 'Old agreement kept for review', $donor, '', 'EUR', 50000, 1.08, '2023-03-01', '2023-04-01', '2024-03-31', ContractRestriction::Restricted->value, 1],
        ];
    }

    public function referenceSheets(array $context): array
    {
        return [
            __('excel.sheet.donors') => [
                'headings' => [__('excel.col.code'), __('excel.col.name_en'), __('excel.col.name_ar')],
                'rows' => Donor::query()->active()->orderBy('code')->get()->map(fn (Donor $donor): array => [$donor->code, $donor->name_en, $donor->name_ar])->all(),
            ],
            __('excel.sheet.restrictions') => [
                'headings' => [__('excel.col.restriction'), __('excel.col.name_en'), __('excel.col.name_ar')],
                'rows' => array_map(fn (ContractRestriction $restriction): array => [$restriction->value, __('contracts.restrictions.'.$restriction->value, [], 'en'), __('contracts.restrictions.'.$restriction->value, [], 'ar')], ContractRestriction::cases()),
            ],
            __('excel.sheet.currencies') => [
                'headings' => [__('excel.col.currency')],
                'rows' => array_map(fn (string $code): array => [$code], $this->currencies->codes()),
            ],
        ];
    }

    /** The agreements' projects: the agreement's number (or title), then the project's cells. */
    public function extraSheet(): ?array
    {
        return ['key' => 'agreement_projects', 'columns' => ['agreement', ...ContractProjectRows::COLUMNS]];
    }

    public function extraExampleRows(array $context): array
    {
        return [
            ['Agreement title', 'PRJ-01', 'Project name', '', '', 70000],
            ['Agreement title', 'PRJ-02', 'Second project', '', '', 50000],
        ];
    }

    public function extraExportRows(array $context): iterable
    {
        foreach ($this->visible() as $contract) {
            foreach ($this->projectRows->rows($contract) as $row) {
                yield [(string) $contract->number, ...$row];
            }
        }
    }

    /** Every project row names an agreement of the first sheet, and is right on its own. */
    public function extraProblems(array $read, array $context): array
    {
        $names = [];
        foreach ($read as $row) {
            foreach ([0, 1] as $column) {
                $name = mb_strtolower(trim((string) ($row['cells'][$column] ?? '')));
                if ($name !== '') {
                    $names[] = $name;
                }
            }
        }

        $problems = [];
        $codes = [];

        foreach ($context['extra'] ?? [] as $row) {
            $agreement = mb_strtolower(trim((string) ($row['cells'][0] ?? '')));
            $sheet = __('excel.sheet.agreement_projects');

            if (! in_array($agreement, $names, true)) {
                $problems[] = __('excel.project_without_agreement', ['sheet' => $sheet, 'row' => $row['row'], 'agreement' => $agreement !== '' ? $agreement : '—']);

                continue;
            }

            $cells = ContractProjectRows::cells($row['cells'], 1);
            foreach ($this->projectRows->problems($cells, $codes[$agreement] ?? []) as $problem) {
                $problems[] = $sheet.', '.__('excel.row').' '.$row['row'].': '.$problem;
            }
            $codes[$agreement][] = mb_strtoupper($cells['project']);
        }

        return $problems;
    }

    protected function check(array $cells, array $before, User $user, array $context): array
    {
        $problems = [];
        $existing = $cells['number'] !== '' ? Contract::query()->where('number', $cells['number'])->first() : null;

        if ($cells['title'] === '' || mb_strlen($cells['title']) > 255) {
            $problems[] = __('excel.title_needed');
        }

        if (! Donor::query()->active()->where('code', strtoupper($cells['donor']))->exists()) {
            $problems[] = __('excel.bad_donor', ['donor' => $cells['donor'] !== '' ? $cells['donor'] : '—']);
        }

        $currency = strtoupper($cells['currency'] !== '' ? $cells['currency'] : 'USD');
        if (! in_array($currency, $this->currencies->codes(), true)) {
            $problems[] = __('excel.bad_currency', ['currency' => $currency, 'allowed' => implode(', ', $this->currencies->codes())]);
        }

        if (! $this->positive($cells['amount'])) {
            $problems[] = __('excel.bad_amount');
        }

        if ($currency !== 'USD' && ! $this->positive($cells['fixed_rate'])) {
            $problems[] = __('excel.bad_rate');
        }

        foreach (['starts_on', 'ends_on'] as $column) {
            if (! $this->isDay($cells[$column])) {
                $problems[] = __('excel.col.'.$column).': '.__('excel.bad_day');
            }
        }

        if ($cells['signed_on'] !== '' && ! $this->isDay($cells['signed_on'])) {
            $problems[] = __('excel.col.signed_on').': '.__('excel.bad_day');
        }

        if ($this->isDay($cells['starts_on']) && $this->isDay($cells['ends_on']) && $cells['ends_on'] < $cells['starts_on']) {
            $problems[] = __('excel.ends_before_start');
        }

        if ($this->restriction($cells['restriction']) === null) {
            $problems[] = __('excel.bad_restriction');
        }

        if ($this->yesNo($cells['archive']) === null) {
            $problems[] = __('excel.bad_yes_no', ['column' => __('excel.col.archive')]);
        }

        if ($cells['number'] !== '' && mb_strlen($cells['number']) > 32) {
            $problems[] = __('excel.bad_agreement_number');
        }

        if ($cells['number'] !== '' && in_array($cells['number'], array_column($before, 'number'), true)) {
            $problems[] = __('excel.twice');
        }

        if ($cells['number'] === '' && in_array(mb_strtolower($cells['title']), array_map(fn (array $earlier): string => mb_strtolower($earlier['title']), array_filter($before, fn (array $earlier): bool => $earlier['number'] === '')), true)) {
            $problems[] = __('excel.twice');
        }

        if ($existing !== null) {
            if ($existing->isApproved() || ! $existing->isOpen()) {
                $problems[] = __('contracts.problem_locked');
            }

            if (! Gate::forUser($user)->allows('screen', ['contracts', 'edit'])) {
                $problems[] = __('excel.no_update_right');
            }
        }

        return ['action' => $existing !== null ? 'update' : 'new', 'problems' => $problems];
    }

    protected function saveRow(array $cells, User $user, array $context): void
    {
        $currency = strtoupper($cells['currency'] !== '' ? $cells['currency'] : 'USD');
        $values = [
            'donor_reference' => $cells['donor_reference'] !== '' ? $cells['donor_reference'] : null,
            'donor_id' => (int) Donor::query()->where('code', strtoupper($cells['donor']))->value('id'),
            'title' => $cells['title'],
            'signed_on' => $cells['signed_on'] !== '' ? $cells['signed_on'] : null,
            'starts_on' => $cells['starts_on'],
            'ends_on' => $cells['ends_on'],
            'currency' => $currency,
            'amount' => str_replace(',', '', $cells['amount']),
            'fixed_rate' => $currency === 'USD' ? '1' : str_replace(',', '', $cells['fixed_rate']),
            'restriction' => $this->restriction($cells['restriction'])?->value,
            ...(Schema::hasColumn('gl_contracts', 'is_archive') ? ['is_archive' => (bool) $this->yesNo($cells['archive'])] : []),
        ];

        $existing = $cells['number'] !== '' ? Contract::query()->where('number', $cells['number'])->first() : null;

        if ($existing !== null) {
            $existing->update($values);
            $contract = $existing;
        } else {
            $contract = Contract::query()->create([
                'number' => $cells['number'] !== '' ? $cells['number'] : Contract::nextNumber((int) substr($cells['starts_on'], 0, 4)),
                ...$values,
                'is_yearly_general' => false,
                'status' => ContractStatus::Draft->value,
                'created_by' => (int) $user->getKey(),
            ]);
        }

        $keys = array_filter([mb_strtolower($cells['number']), mb_strtolower($cells['title'])]);

        foreach ($context['extra'] ?? [] as $row) {
            if (in_array(mb_strtolower(trim((string) ($row['cells'][0] ?? ''))), $keys, true)) {
                $this->projectRows->save($contract, ContractProjectRows::cells($row['cells'], 1));
            }
        }
    }

    /** @return iterable<Contract> */
    private function visible(): iterable
    {
        $user = auth()->user();

        return Contract::query()
            ->visibleTo($user instanceof User ? $this->access->limitedTo($user) : [])
            ->with('donor')
            ->orderByDesc('signed_on')
            ->orderByDesc('id')
            ->get();
    }

    /** The restriction from its key or its name in either language; empty is restricted. */
    private function restriction(string $text): ?ContractRestriction
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return ContractRestriction::Restricted;
        }

        foreach (ContractRestriction::cases() as $restriction) {
            if (in_array($text, [$restriction->value, mb_strtolower(__('contracts.restrictions.'.$restriction->value, [], 'en')), mb_strtolower(__('contracts.restrictions.'.$restriction->value, [], 'ar'))], true)) {
                return $restriction;
            }
        }

        return null;
    }

    private function positive(string $text): bool
    {
        $text = str_replace(',', '', $text);

        return is_numeric($text) && (float) $text > 0;
    }

    private function yesNo(string $text): ?bool
    {
        $text = mb_strtolower(trim($text));

        return match (true) {
            in_array($text, self::YES, true) => true,
            in_array($text, self::NO, true) => false,
            default => null,
        };
    }

    private function isDay(string $text): bool
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : false;

        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $text;
    }
}
