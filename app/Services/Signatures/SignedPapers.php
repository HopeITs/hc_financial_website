<?php

namespace App\Services\Signatures;

use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Models\MicroItem;
use App\Models\MicroLoan;
use App\Models\Payroll;
use App\Models\PayrollLine;
use App\Models\Purchase;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Services\Purchasing\PurchaseFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * The papers that are signed electronically (finance request of 2026-12-22): the vouchers, the payrolls (with their
 * payslips), the purchase orders and the micro-project payment orders. For each it tells:
 *
 * - its boxes: who prepared it and who approved it, taken from the paper itself, so nobody signs a box that is not theirs;
 * - its fingerprint for a box: what the paper says, with that box's own person and time. A paper changed after it was
 *   signed, or sent back and approved again, has another fingerprint, and the earlier signature no longer stands on it.
 *
 * A paper has no boxes while it is still being prepared.
 */
class SignedPapers
{
    public const VOUCHER = 'voucher';

    public const PAYROLL = 'payroll';

    public const PURCHASE = 'purchase';

    public const MICRO = 'micro';

    public const PREPARED = 'prepared';

    public const APPROVED = 'approved';

    /** The kinds of the approvals inbox that are signed papers: kind => paper. */
    public const INBOX = ['vouchers' => self::VOUCHER, 'payrolls' => self::PAYROLL, 'purchases' => self::PURCHASE, 'micro' => self::MICRO];

    public function find(string $type, string $id): ?Model
    {
        return match ($type) {
            self::VOUCHER => Voucher::query()->find($id),
            self::PAYROLL => Schema::hasTable('gl_payrolls') ? Payroll::query()->find((int) $id) : null,
            self::PURCHASE => Schema::hasTable('gl_purchases') ? Purchase::query()->find((int) $id) : null,
            self::MICRO => Schema::hasColumn('gl_micro_loans', 'approvals') ? MicroLoan::query()->find((int) $id) : null,
            default => null,
        };
    }

    /**
     * The boxes of a paper as it stands: the box => who it belongs to, and when they approved.
     *
     * @return array<string, array{user: int, at: string}>
     */
    public function boxes(Model $paper): array
    {
        return match (true) {
            $paper instanceof Voucher => $this->voucherBoxes($paper),
            $paper instanceof Payroll => $paper->status === Payroll::DRAFT ? [] : $this->fileBoxes($paper->prepared_by, $paper->approvals),
            $paper instanceof Purchase => in_array($paper->stage, [Purchase::SOURCING, Purchase::CANCELLED], true) ? [] : $this->fileBoxes($paper->created_by, $paper->approvals),
            $paper instanceof MicroLoan => in_array($paper->stage, [...MicroLoan::EDITABLE, MicroLoan::CANCELLED], true) ? [] : $this->fileBoxes((int) $paper->created_by, $paper->approvals),
            default => [],
        };
    }

    /** The fingerprint of a paper for one of its boxes; null when the paper has no such box now. */
    public function fingerprint(Model $paper, string $role): ?string
    {
        $box = $this->boxes($paper)[$role] ?? null;

        if ($box === null) {
            return null;
        }

        $says = match (true) {
            $paper instanceof Voucher => $this->voucher($paper),
            $paper instanceof Payroll => $this->payroll($paper),
            $paper instanceof Purchase => $this->purchase($paper),
            $paper instanceof MicroLoan => $this->micro($paper),
            default => [],
        };

        return hash('sha256', json_encode([$says, $role, $box['user'], $box['at']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** What a box is called: "Prepared by", or "Approved by (Financial Manager)" where several people approve. */
    public static function roleLabel(string $role): string
    {
        $step = str_starts_with($role, self::APPROVED.'_') ? RoleId::tryFrom((int) substr($role, strlen(self::APPROVED) + 1)) : null;

        return $step !== null ? __('signatures.roles.approved').' ('.$step->label().')' : __('signatures.roles.'.$role);
    }

    /**
     * A donor receipt above the limit has a first approval before the last one, kept in the voucher's history.
     *
     * @return array<string, array{user: int, at: string}>
     */
    private function voucherBoxes(Voucher $voucher): array
    {
        $boxes = [self::PREPARED => ['user' => (int) $voucher->prepared_by, 'at' => '']];

        foreach ($voucher->audits()->where('action', 'approve_step')->orderBy('id')->get() as $step) {
            $boxes[self::APPROVED.'_'.$step->new_value] = ['user' => (int) $step->changed_by, 'at' => (string) $step->getRawOriginal('created_at')];
        }

        if ($voucher->status !== VoucherStatus::PendingApproval && $voucher->approved_by !== null) {
            $boxes[self::APPROVED] = ['user' => (int) $voucher->approved_by, 'at' => (string) $voucher->approved_at?->format('Y-m-d H:i:s')];
        }

        return $boxes;
    }

    /**
     * @param  list<array{role: int, user: int, name: string, at: string}>|null  $approvals
     * @return array<string, array{user: int, at: string}>
     */
    private function fileBoxes(int $preparer, ?array $approvals): array
    {
        $boxes = [self::PREPARED => ['user' => $preparer, 'at' => '']];

        foreach ($approvals ?? [] as $step) {
            $boxes[self::APPROVED.'_'.(int) $step['role']] = ['user' => (int) $step['user'], 'at' => (string) $step['at']];
        }

        return $boxes;
    }

    /** @return list<mixed> */
    private function voucher(Voucher $voucher): array
    {
        return [
            (string) $voucher->id, $voucher->type->value, $voucher->date->toDateString(), (string) $voucher->description,
            $voucher->lines()->get()->map(fn (VoucherLine $line): array => [
                $line->account_code, $line->currency, (string) $line->debit_orig, (string) $line->credit_orig, (string) $line->rate,
                (string) $line->debit_usd, (string) $line->credit_usd, (string) $line->project_code,
            ])->all(),
        ];
    }

    /** @return list<mixed> */
    private function payroll(Payroll $payroll): array
    {
        return [
            $payroll->project_code, $payroll->month->toDateString(), $payroll->pay_currency, (string) $payroll->rate,
            $payroll->lines()->reorder('employee_id')->orderBy('id')->get()->map(fn (PayrollLine $line): array => [
                $line->employee_id, $line->name, $line->currency, (string) $line->basic_pay, (string) $line->adjustment,
                (string) $line->unpaid_leave, (string) $line->other_deductions, (string) $line->net, (string) $line->net_paid,
            ])->all(),
        ];
    }

    /**
     * The order as awarded; what is received and invoiced after it is not part of what was signed.
     *
     * @return list<mixed>
     */
    private function purchase(Purchase $purchase): array
    {
        return [
            $purchase->project_code, $purchase->title, $purchase->currency, $purchase->awarded_quote_id, (string) $purchase->other_charges,
            array_map(fn (array $line): array => [
                $line['item']->description, (string) $line['item']->unit, (string) $line['item']->quantity, (string) $line['item']->estimated_price, $line['price'],
            ], app(PurchaseFiles::class)->orderLines($purchase)),
        ];
    }

    /**
     * The payment order as submitted; the invoices and the extra amount that come after it are not part of what was signed.
     *
     * @return list<mixed>
     */
    private function micro(MicroLoan $file): array
    {
        return [
            $file->beneficiary, (string) $file->national_number, (string) $file->project_number, $file->currency, (string) $file->rate,
            (string) $file->requested_amount, (string) $file->seizure_fee, (string) $file->recovery_percent, (string) $file->instalment_amount,
            $file->items()->get()->map(fn (MicroItem $item): array => [$item->name, (string) $item->kind, (string) $item->quantity, $item->condition])->all(),
        ];
    }
}
