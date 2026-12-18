<?php

namespace App\Services\Ledger;

use App\Models\AssetMovement;
use App\Models\Contract;
use App\Models\ContractReceipt;
use App\Models\MicroLoan;
use App\Models\MicroPurchase;
use App\Models\Payroll;
use App\Models\Purchase;
use App\Models\PurchaseQuote;
use App\Models\RequestQuote;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Navigation;
use Illuminate\Support\Facades\Schema;

/**
 * The papers of the operation a voucher records (finance request of 2026-12-18: every financial movement carries its
 * document), found from the voucher itself, so nothing has to be attached by hand twice:
 *
 * - a payroll's payment: the payslips and the payroll summary;
 * - a purchase file's payment: its purchase request, bid analysis, purchase order, receiving note, payment request and
 *   the awarded supplier's quote;
 * - a micro-project file's voucher: its payment order, the merchant's invoice scanned with it, and on the closing the
 *   delivery protocol and the trust bond;
 * - a voucher on a project's request: the request and its quotes;
 * - a donor instalment's receipt: the agreement;
 * - a fixed asset's movement: its handover form.
 *
 * Each paper is listed only to a person who may open its screen.
 */
class VoucherSourceDocuments
{
    /** @return list<array{label: string, url: string}> */
    public function for(Voucher $voucher, User $user): array
    {
        return [
            ...$this->payroll($voucher, $user),
            ...$this->purchase($voucher, $user),
            ...$this->microFile($voucher, $user),
            ...$this->request($voucher, $user),
            ...$this->agreement($voucher, $user),
            ...$this->assetMovement($voucher, $user),
        ];
    }

    /** @return list<array{label: string, url: string}> */
    private function payroll(Voucher $voucher, User $user): array
    {
        if (! Schema::hasTable('gl_payrolls') || ! $user->canOnScreen('payroll')) {
            return [];
        }

        $documents = [];
        foreach (Payroll::query()->where('voucher_id', $voucher->id)->get() as $payroll) {
            $name = ['project' => $payroll->project_code, 'month' => $payroll->month->format('m/Y')];
            foreach (['payslips', 'summary'] as $form) {
                $documents[] = ['label' => __('voucher_files.sources.payroll_'.$form, $name), 'url' => route(Navigation::routeName('payroll').'.print', ['payroll' => $payroll->id, 'form' => $form])];
            }
        }

        return $documents;
    }

    /** @return list<array{label: string, url: string}> */
    private function purchase(Voucher $voucher, User $user): array
    {
        if (! Schema::hasTable('gl_purchases') || ! $user->canOnScreen('purchases')) {
            return [];
        }

        $documents = [];
        foreach (Purchase::query()->where('voucher_id', $voucher->id)->get() as $purchase) {
            $forms = ['pr'];
            if ($purchase->quotes()->exists()) {
                $forms[] = 'cba';
            }
            if ($purchase->awarded_quote_id !== null) {
                $forms[] = 'po';
            }
            if ($purchase->received_on !== null) {
                $forms[] = $purchase->kind === Purchase::SERVICE ? 'srn' : 'grn';
                $forms[] = 'rdp';
            }

            foreach ($forms as $form) {
                $documents[] = [
                    'label' => __('voucher_files.sources.purchase_form', ['form' => __('purchases.forms.'.$form), 'number' => $purchase->number(strtoupper($form))]),
                    'url' => route(Navigation::routeName('purchases').'.print', ['purchase' => $purchase->id, 'form' => $form]),
                ];
            }

            $quote = $purchase->awarded_quote_id !== null ? PurchaseQuote::query()->find($purchase->awarded_quote_id) : null;
            if ($quote !== null && (string) $quote->stored_path !== '') {
                $documents[] = ['label' => __('voucher_files.sources.supplier_quote', ['supplier' => $quote->supplier]), 'url' => route(Navigation::routeName('purchases').'.quote', ['quote' => $quote->id])];
            }
        }

        return $documents;
    }

    /** @return list<array{label: string, url: string}> */
    private function microFile(Voucher $voucher, User $user): array
    {
        if (! Schema::hasTable('gl_micro_purchases') || ! $user->canOnScreen('microfiles')) {
            return [];
        }

        $print = fn (MicroLoan $file, string $form): array => [
            'label' => __('voucher_files.sources.micro_form', ['form' => __('micro.forms.'.$form), 'beneficiary' => $file->beneficiary]),
            'url' => route(Navigation::routeName('microfiles').'.print', ['file' => $file->id, 'form' => $form]),
        ];
        $documents = [];

        foreach (MicroPurchase::query()->with('loan')->where('voucher_id', $voucher->id)->get() as $purchase) {
            if ($purchase->loan !== null) {
                $documents[] = $print($purchase->loan, 'order');
            }
            if ((string) $purchase->stored_path !== '') {
                $documents[] = [
                    'label' => __('voucher_files.sources.micro_invoice', ['merchant' => (string) $purchase->merchant, 'number' => (string) $purchase->number]),
                    'url' => route(Navigation::routeName('microfiles').'.document', ['kind' => 'invoice', 'id' => $purchase->id]),
                ];
            }
        }

        foreach (MicroLoan::query()->where('closing_voucher_id', $voucher->id)->get() as $file) {
            $documents[] = $print($file, 'protocol');
            $documents[] = $print($file, 'bond');
        }

        return $documents;
    }

    /** @return list<array{label: string, url: string}> */
    private function request(Voucher $voucher, User $user): array
    {
        $requestId = $voucher->getAttribute('request_id');
        if ($requestId === null || ! $user->canOnScreen('requests')) {
            return [];
        }

        $documents = [['label' => __('voucher_files.sources.request', ['number' => $requestId]), 'url' => route(Navigation::routeName('requests'), ['request' => $requestId])]];

        if (Schema::hasTable('gl_request_quotes')) {
            foreach (RequestQuote::query()->where('request_id', $requestId)->orderBy('id')->get() as $quote) {
                $documents[] = ['label' => __('voucher_files.sources.request_quote', ['name' => $quote->original_name]), 'url' => route(Navigation::routeName('requests').'.quote', ['quote' => $quote->id])];
            }
        }

        return $documents;
    }

    /** @return list<array{label: string, url: string}> */
    private function agreement(Voucher $voucher, User $user): array
    {
        if (! Schema::hasTable('gl_contract_receipts') || ! $user->canOnScreen('contracts')) {
            return [];
        }

        $ids = ContractReceipt::query()->where('voucher_id', $voucher->id)->distinct()->pluck('contract_id');

        return Contract::query()->whereIn('id', $ids)->orderBy('number')->get()
            ->map(fn (Contract $contract): array => [
                'label' => __('voucher_files.sources.agreement', ['number' => $contract->number, 'title' => $contract->title]),
                'url' => route('funding.agreements.show', ['contract' => $contract->id]),
            ])->values()->all();
    }

    /** @return list<array{label: string, url: string}> */
    private function assetMovement(Voucher $voucher, User $user): array
    {
        if (! Schema::hasTable('gl_asset_movements') || ! $user->canOnScreen('assets')) {
            return [];
        }

        return AssetMovement::query()->where('voucher_id', $voucher->id)->get()
            ->map(fn (AssetMovement $movement): array => [
                'label' => __('voucher_files.sources.asset_movement', ['kind' => __('assets.kinds.'.$movement->kind)]),
                'url' => route('operations.assets.movement', ['movement' => $movement->id]),
            ])->values()->all();
    }
}
