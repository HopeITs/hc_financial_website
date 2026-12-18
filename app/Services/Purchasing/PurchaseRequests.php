<?php

namespace App\Services\Purchasing;

use App\Enums\RequestStatus;
use App\Models\LedgerRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\RequestApproval;
use App\Models\RequestAudit;
use App\Models\User;
use App\Services\Ledger\Currencies;
use App\Services\Requests\RequestWorkflow;
use App\Services\Treasury\MonthlyRates;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The request a purchase file is (finance decision of 2026-12-11): a centre's purchase file needs no approved request
 * before it, like a micro-project file. When its purchase order is approved, the approved request is made from it, so
 * everything that hangs on a request works as before: the payment voucher links to it (rule 14), the project's
 * allocation is made from it and the reports find it.
 *
 * The request is an extra request of the project for this month, one line per budget line at the awarded prices (the
 * other charges on the first one, as on the payment voucher), approved by the purchase order's own approvals.
 */
class PurchaseRequests
{
    public function __construct(
        private readonly Currencies $currencies,
        private readonly MonthlyRates $monthly,
        private readonly RequestWorkflow $workflow,
    ) {}

    /**
     * Makes the approved request of a purchase file whose order has just been approved.
     *
     * @param  list<array{item: PurchaseItem, price: string, total: string, brand: string|null}>  $orderLines  the order at the awarded prices
     */
    public function approvedFor(Purchase $purchase, array $orderLines, User $by): LedgerRequest
    {
        $rate = $this->rate($purchase);
        $amounts = [];

        foreach ($orderLines as $line) {
            $key = (string) $line['item']->budget_line_key;
            $amounts[$key] = bcadd($amounts[$key] ?? Money::zero(), $line['total'], 2);
        }

        $charges = Money::normalize($purchase->other_charges);
        if ($amounts !== [] && bccomp($charges, '0', 2) === 1) {
            $first = array_key_first($amounts);
            $amounts[$first] = bcadd($amounts[$first], $charges, 2);
        }

        $lines = [];
        $total = Money::zero();

        foreach ($amounts as $key => $amount) {
            $usd = $this->currencies->toUsd($purchase->currency, $amount, $rate);
            $total = bcadd($total, $usd, 2);
            $lines[] = [
                'budget_line_key' => (string) $key, 'amount' => $amount, 'currency' => $purchase->currency, 'rate' => $rate, 'amount_usd' => $usd,
                'note' => $purchase->number('PO'),
            ];
        }

        $approvals = $purchase->approvals ?? [];
        $first = $approvals[0]['at'] ?? null;

        $request = LedgerRequest::query()->create([
            'type' => LedgerRequest::EXTRA, 'project_code' => $purchase->project_code, 'month' => now()->startOfMonth()->toDateString(),
            'category' => null, 'amount' => $total, 'currency' => 'USD', 'status' => RequestStatus::Approved->value,
            'description' => mb_substr(__('purchases.request_description', ['order' => $purchase->number('PO'), 'title' => $purchase->title]), 0, 255),
            'requested_by' => $purchase->created_by, 'submitted_at' => $first ?? now(), 'decided_by' => (int) $by->getAuthIdentifier(), 'decided_at' => now(),
        ]);
        $request->lines()->createMany($lines);

        foreach (array_values($approvals) as $index => $step) {
            RequestApproval::query()->create([
                'request_id' => $request->id, 'step' => $index + 1, 'role_id' => (int) $step['role'], 'decision' => 'approved',
                'decided_by' => (int) $step['user'], 'decided_at' => $step['at'],
            ]);
        }

        RequestAudit::query()->create([
            'request_id' => $request->id, 'action' => 'create', 'field' => 'purchase', 'old_value' => null, 'new_value' => $purchase->number('PO'),
            'changed_by' => (int) $by->getAuthIdentifier(), 'reason' => __('purchases.request_made', ['order' => $purchase->number('PO')]),
        ]);

        return $request->refresh();
    }

    /**
     * The project's allocation voucher(s) of the request, as when a request is approved on its own screen.
     *
     * @return array<int, string> what is missing; empty when the vouchers exist
     */
    public function allocate(LedgerRequest $request, User $by): array
    {
        return $this->workflow->allocate($by, $request);
    }

    /** @return numeric-string the rate of the file's currency for the request's lines: the month's, 1 for dollars */
    private function rate(Purchase $purchase): string
    {
        if ($purchase->currency === Currencies::BASE) {
            return Money::normalize('1', 6);
        }

        $rate = $this->monthly->forDay($purchase->currency, CarbonImmutable::today())['rate'] ?? null;

        return $rate !== null && bccomp(Money::normalize($rate, 6), '0', 6) === 1 ? Money::normalize($rate, 6) : Money::normalize('1', 6);
    }
}
