<?php

namespace App\Services\Ledger;

use App\Enums\RoleId;
use App\Enums\ScreenAction;
use App\Enums\VoucherStatus;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherAudit;
use App\Models\VoucherBudgetDecision;
use App\Services\Access\RolePermissions;
use App\Services\Approvals\ApprovalChain;
use App\Services\Assets\FixedAssets;
use App\Services\Budget\BudgetControl;
use App\Services\Entries\ProjectRevenues;
use App\Services\Ledger\Rules\ApproverIsNotPreparer;
use App\Services\Loans\MicroLoans;
use App\Services\Payroll\Payrolls;
use App\Services\Purchasing\PurchaseFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Approving and rejecting a pending voucher. Approving needs the approve action on the vouchers screen and the
 * role's limit (the approval policy), never the person who prepared it (rule 7), and every posting rule must still
 * hold, including an open month (rule 8). A donor receipt takes the chain of steps (Financial Manager, then above
 * USD 2,000 the General Manager): each step before the last is recorded in the audit trail and the voucher stays pending.
 * Rejecting needs the approve action too and a reason; the voucher keeps its
 * number and is soft deleted, with the reason in its audit trail. Workflow breaks are reported as rule 0.
 */
class VoucherApprovals
{
    public function __construct(private readonly PostVoucher $posting, private readonly ApprovalChain $chain) {}

    /** @throws LedgerRuleException */
    public function approve(Voucher $voucher, User $approver): Voucher
    {
        return DB::transaction(function () use ($voucher, $approver) {
            $voucher = Voucher::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $approverId = (int) $approver->getAuthIdentifier();
            $violations = [];

            if ($voucher->status !== VoucherStatus::PendingApproval) {
                $violations[] = new Violation(0, __('ledger.rules.not_pending'));
            } else {
                if (! $approver->isSuperUser()) {
                    array_push($violations, ...(new ApproverIsNotPreparer)->check($voucher, $approverId));
                }

                if ($violations === [] && ! Gate::forUser($approver)->allows('approve', $voucher)) {
                    $violations[] = new Violation(0, __('ledger.rules.approval_not_allowed'));
                }

                if ($violations === []) {
                    array_push($violations, ...$this->posting->recheck($voucher));
                }

                // Budget control (2026-12-16): an overrun or a spend outside the budget waits for the Financial Manager's decision.
                if ($violations === [] && Schema::hasTable('gl_voucher_budget_decisions')) {
                    foreach (app(BudgetControl::class)->undecided($voucher) as $exception) {
                        $violations[] = new Violation(0, $exception['kind'] === VoucherBudgetDecision::OVERRUN
                            ? __('budget.needs_decision_overrun', ['line' => $exception['budget_line_key']])
                            : __('budget.needs_decision_outside', ['project' => $exception['project_code'], 'account' => $exception['account_code']]));
                    }
                }
            }

            if ($violations !== []) {
                throw new LedgerRuleException($violations);
            }

            if ($voucher->isDonorReceipt()) {
                $done = $voucher->approvedSteps();
                $step = $this->chain->nextStep($voucher->approvalAmount(), $done);

                if ($step !== null && $this->chain->nextStep($voucher->approvalAmount(), [...$done, $step]) !== null) {
                    VoucherAudit::query()->create(['voucher_id' => $voucher->id, 'action' => 'approve_step', 'field' => 'step', 'new_value' => (string) $step->value, 'changed_by' => $approverId]);

                    return $voucher->refresh();
                }
            }

            $voucher->update(['status' => VoucherStatus::Approved, 'approved_by' => $approverId, 'approved_at' => now()]);
            VoucherAudit::query()->create(['voucher_id' => $voucher->id, 'action' => 'approve', 'changed_by' => $approverId]);

            return $voucher->refresh();
        });
    }

    /** @throws LedgerRuleException */
    public function reject(Voucher $voucher, User $rejector, string $reason): void
    {
        DB::transaction(function () use ($voucher, $rejector, $reason) {
            $voucher = Voucher::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $rejectorId = (int) $rejector->getAuthIdentifier();
            $violations = [];

            if ($voucher->status !== VoucherStatus::PendingApproval) {
                $violations[] = new Violation(0, __('ledger.rules.not_pending'));
            } elseif (! $rejector->canOnScreen('vouchers', ScreenAction::Approve)) {
                $violations[] = new Violation(0, __('ledger.rules.approval_not_allowed'));
            } elseif (! $voucher->isDonorReceipt() && ! $rejector->isSuperUser() && ! $this->hasLegacyApproval($rejector)) {
                $violations[] = new Violation(0, __('ledger.rules.approval_not_allowed'));
            } elseif ($voucher->prepared_by === $rejectorId && ! $rejector->isSuperUser()) {
                $violations[] = new Violation(0, __('ledger.rules.reject_own'));
            }

            if (trim($reason) === '') {
                $violations[] = new Violation(0, __('ledger.rules.reject_reason'));
            }

            if ($violations !== []) {
                throw new LedgerRuleException($violations);
            }

            VoucherAudit::query()->create(['voucher_id' => $voucher->id, 'action' => 'reject', 'changed_by' => $rejectorId, 'reason' => trim($reason)]);
            // A rejected micro-loan repayment or write-off goes back to the instalments it settled.
            app(MicroLoans::class)->forgetVoucher($voucher);
            // A rejected purchase payment puts its purchase file back to "received" (2026-11-24).
            if (Schema::hasTable('gl_purchases')) {
                app(PurchaseFiles::class)->forgetVoucher($voucher);
            }
            // A rejected payroll voucher puts its payroll back to "approved".
            if (Schema::hasTable('gl_payrolls')) {
                app(Payrolls::class)->forgetVoucher($voucher);
            }
            // A rejected day's takings no longer count in the project revenues.
            if (Schema::hasTable('gl_revenue_sheets')) {
                app(ProjectRevenues::class)->forgetVoucher($voucher);
            }
            // A rejected write-off or sale puts the fixed asset back (finance request of 2026-11-28).
            if (Schema::hasTable('gl_assets')) {
                app(FixedAssets::class)->forgetVoucher($voucher);
            }
            $voucher->delete();
        });
    }

    /** The General Manager reaches the vouchers screen for donor receipts only; any other voucher is for the roles of the Windows program. */
    private function hasLegacyApproval(User $user): bool
    {
        return collect($user->roleIds())->contains(fn (RoleId $role) => ! $role->isWebOnly()
            && app(RolePermissions::class)->allows($role, 'vouchers', ScreenAction::Approve->value));
    }
}
