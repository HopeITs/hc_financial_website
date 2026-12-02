<?php

namespace App\Services\Ledger;

use App\Enums\FundSource;
use App\Models\GlAccount;
use App\Models\GlBudgetLine;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Services\Excel\HopeWorkbook;

/**
 * Vouchers to and from Excel (finance decision of 2026-11-20). One row per line, in columns that the import reads back
 * (VoucherImport::COLUMNS), then a few that only say more (status, account name, line description, dollars). The
 * template is the same table, empty but for two example vouchers, with the accounts and the budget lines on their own
 * sheets to copy codes from. In Arabic the sheets open right to left.
 */
class VoucherExport
{
    /** The most vouchers one export writes. */
    public const MAX_VOUCHERS = 5000;

    /** The columns after the import's, written for reading only. */
    public const EXTRA_COLUMNS = ['status', 'account_name', 'line_description', 'debit_usd', 'credit_usd'];

    /**
     * @param  list<string>  $voucherIds
     * @return string Path of a temporary file the caller sends and deletes.
     */
    public function xlsx(array $voucherIds, bool $rtl): string
    {
        $arabic = app()->getLocale() === 'ar';

        // The lines are read 200 vouchers at a time while the table is written.
        $rows = function () use ($voucherIds, $arabic): \Generator {
            foreach (array_chunk($voucherIds, 200) as $chunk) {
                $vouchers = Voucher::withTrashed()->with('lines.account')->whereIn('id', $chunk)->get()->keyBy('id');

                foreach ($chunk as $id) {
                    $voucher = $vouchers->get($id);
                    if ($voucher === null) {
                        continue;
                    }

                    foreach ($voucher->lines->sortBy('line_no') as $line) {
                        yield $this->line($voucher, $line, $arabic);
                    }
                }
            }
        };

        return (new HopeWorkbook($rtl))
            ->sheet(__('vouchers.excel.sheet_vouchers'))
            ->table($this->headings([...VoucherImport::COLUMNS, ...self::EXTRA_COLUMNS]), $rows())
            ->save();
    }

    /** @return string Path of the template, a temporary file the caller sends and deletes. */
    public function template(bool $rtl): string
    {
        $arabic = app()->getLocale() === 'ar';

        return (new HopeWorkbook($rtl))
            ->sheet(__('vouchers.excel.sheet_vouchers'))
            ->table($this->headings(VoucherImport::COLUMNS), $this->examples())
            ->sheet(__('vouchers.excel.sheet_accounts'))
            ->table(
                [__('vouchers.excel.col.account'), __('vouchers.excel.col.account_name'), __('vouchers.excel.col.currency'), __('vouchers.excel.needs')],
                GlAccount::query()->where('level', 'posting')->where('is_active', true)->orderBy('code')->get()
                    ->map(fn (GlAccount $account): array => [$account->code, $arabic ? $account->name_ar : $account->name_en, (string) $account->currency, implode(', ', (array) $account->required_tags)])->all(),
            )
            ->sheet(__('vouchers.excel.sheet_budget_lines'))
            ->table(
                [__('vouchers.excel.col.budget_line'), __('vouchers.excel.col.project'), __('vouchers.excel.col.account')],
                GlBudgetLine::query()->orderBy('key')->get()
                    ->map(fn (GlBudgetLine $budgetLine): array => [$budgetLine->key, $budgetLine->project_code, $budgetLine->account_code])->all(),
            )
            ->save();
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function headings(array $columns): array
    {
        return array_map(fn (string $column): string => __('vouchers.excel.col.'.$column), $columns);
    }

    /** @return list<string|float|null> */
    private function line(Voucher $voucher, VoucherLine $line, bool $arabic): array
    {
        $amount = fn (mixed $value): ?float => bccomp((string) $value, '0', 2) === 1 ? (float) $value : null;

        return [
            $voucher->id,
            $voucher->type->value,
            $voucher->date->toDateString(),
            (string) $voucher->description,
            $voucher->request_id !== null ? (string) $voucher->request_id : '',
            $line->account_code,
            (string) $line->project_code,
            (string) $line->budget_line_key,
            $line->currency,
            $amount($line->debit_orig),
            $amount($line->credit_orig),
            $line->currency === Currencies::BASE ? null : (float) $line->rate,
            (string) $line->contact,
            (string) $line->center,
            (string) $line->fund_source?->value,
            $voucher->trashed() ? __('vouchers.status.rejected') : $voucher->status->label(),
            $line->account !== null ? ($arabic ? $line->account->name_ar : $line->account->name_en) : '',
            (string) $line->reason,
            (float) $line->debit_usd,
            (float) $line->credit_usd,
        ];
    }

    /** @return list<list<string|float|null>> two example vouchers of the template: a payment on a budget line, and a journal */
    private function examples(): array
    {
        $budgetLine = GlBudgetLine::query()->with('project')->orderBy('key')->first();
        $date = now()->toDateString();
        $fundSource = ($budgetLine?->project?->donor ?? '') !== '' ? FundSource::DonorGrant : FundSource::ChcOwnFunds;

        return [
            ['1', 'CPV', $date, __('vouchers.excel.example_payment'), '', '', $budgetLine?->project_code ?? 'PROJECT', $budgetLine?->key ?? 'PROJECT|Budget line', 'USD', 100, null, null, __('vouchers.excel.example_supplier'), '', $fundSource->value],
            ['1', 'CPV', $date, '', '', '1111', '', '', 'USD', null, 100, null, '', '', ''],
            ['2', 'JV', $date, __('vouchers.excel.example_journal'), '', '5503', '', '', 'USD', 10, null, null, '', '', ''],
            ['2', 'JV', $date, '', '', '1111', '', '', 'USD', null, 10, null, '', '', ''],
        ];
    }
}
