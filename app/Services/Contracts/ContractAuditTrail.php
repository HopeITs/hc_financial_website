<?php

namespace App\Services\Contracts;

use App\Models\Contract;
use App\Models\ContractAudit;
use App\Models\ContractInstalment;
use App\Models\ContractReceipt;
use App\Models\GlBudgetLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Writes an agreement's audit trail (`gl_contract_audit`): budget lines added, removed or imported, and the agreement
 * deleted. Each entry says whether the agreement was already approved, since a budget may still change after approval.
 */
class ContractAuditTrail
{
    /** @param  string  $source  how the line came in: `form` (typed) or `excel` (an import) */
    public function lineAdded(Contract $contract, GlBudgetLine $line, User $by, string $source = 'form'): void
    {
        $this->record($contract, ContractAudit::BUDGET_LINE_ADDED, $by, $line->project_code, $line->key, $this->lineDetails($line) + ['source' => $source]);
    }

    public function lineRemoved(Contract $contract, GlBudgetLine $line, User $by): void
    {
        $this->record($contract, ContractAudit::BUDGET_LINE_REMOVED, $by, $line->project_code, $line->key, $this->lineDetails($line));
    }

    /**
     * A budget line changed: what it was and what it is now.
     *
     * @param  array{name: string, account: string, amount: string, currency: string, project: string}  $before
     */
    public function lineChanged(Contract $contract, GlBudgetLine $line, array $before, User $by): void
    {
        $this->record($contract, ContractAudit::BUDGET_LINE_CHANGED, $by, $line->project_code, $line->key, [
            'before' => $before, 'after' => $this->lineDetails($line) + ['project' => $line->project_code],
        ]);
    }

    /** A project's share of the agreement changed. */
    public function shareChanged(Contract $contract, string $projectCode, string $before, string $after, User $by): void
    {
        $this->record($contract, ContractAudit::SHARE_CHANGED, $by, $projectCode, null, [
            'before' => $before, 'after' => $after, 'currency' => $contract->currency,
        ]);
    }

    /** A project was taken off the agreement, with how many of its budget lines went with it. */
    public function shareRemoved(Contract $contract, string $projectCode, string $projectName, string $amount, int $lines, User $by): void
    {
        $this->record($contract, ContractAudit::SHARE_REMOVED, $by, $projectCode, null, [
            'name' => $projectName, 'amount' => $amount, 'currency' => $contract->currency, 'lines' => $lines,
        ]);
    }

    public function instalmentRemoved(Contract $contract, ContractInstalment $instalment, User $by): void
    {
        $this->record($contract, ContractAudit::INSTALMENT_REMOVED, $by, null, null, [
            'name' => __('contracts.instalment_label', ['number' => $instalment->number, 'date' => $instalment->due_on?->format('d/m/Y')]),
            'amount' => (string) $instalment->amount, 'currency' => $contract->currency,
        ]);
    }

    /**
     * @param  list<array{name: string, account: string, amount: string}>  $lines
     */
    public function budgetImported(Contract $contract, string $projectCode, array $lines, User $by): void
    {
        $total = array_reduce($lines, fn (string $sum, array $line): string => bcadd($sum, (string) $line['amount'], 2), '0.00');

        $this->record($contract, ContractAudit::BUDGET_IMPORTED, $by, $projectCode, null, [
            'lines' => count($lines), 'total' => $total, 'currency' => $contract->currency,
        ]);
    }

    public function receiptLinked(Contract $contract, ContractInstalment $instalment, ContractReceipt $receipt, User $by): void
    {
        $this->record($contract, ContractAudit::RECEIPT_LINKED, $by, null, null, $this->receiptDetails($contract, $instalment, $receipt));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function agreementDeleted(Contract $contract, User $by, array $details): void
    {
        $this->record($contract, ContractAudit::AGREEMENT_DELETED, $by, null, null, $details);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(Contract $contract, string $action, User $by, ?string $projectCode, ?string $lineKey, array $details): void
    {
        ContractAudit::query()->create([
            'contract_id' => $contract->id,
            'contract_number' => $contract->number,
            'action' => $action,
            'project_code' => $projectCode,
            'budget_line_key' => $lineKey,
            'details' => $details,
            'after_approval' => $contract->isApproved(),
            'changed_by' => (int) $by->getKey(),
        ]);
    }

    /**
     * The latest entries of one agreement's trail, newest first, of the given actions only when some are given.
     *
     * @param  list<string>  $actions
     * @return Collection<int, ContractAudit>
     */
    public function latest(Contract $contract, int $limit = 50, array $actions = []): Collection
    {
        return ContractAudit::query()->where('contract_id', $contract->id)
            ->when($actions !== [], fn ($query) => $query->whereIn('action', $actions))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array{instalment: int, voucher: string, amount: string, amount_usd: string, currency: string} */
    private function receiptDetails(Contract $contract, ContractInstalment $instalment, ContractReceipt $receipt): array
    {
        return [
            'instalment' => $instalment->number, 'voucher' => $receipt->voucher_id,
            'amount' => (string) $receipt->amount, 'amount_usd' => (string) $receipt->amount_usd, 'currency' => $contract->currency,
        ];
    }

    /** @return array{name: string, account: string, amount: string, currency: string} */
    private function lineDetails(GlBudgetLine $line): array
    {
        return ['name' => $line->name, 'account' => $line->account_code, 'amount' => (string) $line->budget, 'currency' => $line->currency];
    }
}
