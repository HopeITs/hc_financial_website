<?php

namespace App\Livewire;

use App\Models\Contract;
use App\Models\User;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\TrackingAgreements;
use App\Services\Projects\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An agreement's link with HC Tracking (finance request of 2026-12-01), on its page: which Tracking agreement it came
 * from, a refresh from Tracking while it is not approved, and the transfers Tracking follows for it.
 */
class TrackingLink extends Component
{
    #[Locked]
    public int $contractId;

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function refreshFromTracking(TrackingAgreements $tracking): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);

        try {
            $notes = $tracking->refresh($this->contract());
        } catch (ContractException $refused) {
            $this->notice = null;
            $this->problems = $refused->problems;

            return;
        }

        $this->problems = $notes;
        $this->notice = __('tracking.refreshed');
        $this->dispatch('budget-changed');
    }

    public function render(TrackingAgreements $tracking): View
    {
        $contract = $this->contract();
        $linked = $contract->tracking_agreement_id !== null;
        $available = $linked && $tracking->isAvailable();

        return view('livewire.tracking-link', [
            'contract' => $contract,
            'linked' => $linked,
            'available' => $available,
            'transfers' => $available ? $tracking->transfers($contract) : [],
            'canRefresh' => $available && ! $contract->isApproved() && Gate::allows('screen', ['contracts', 'edit']),
        ]);
    }

    private function contract(): Contract
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return Contract::query()->visibleTo(app(ProjectAccess::class)->limitedTo($user))->findOrFail($this->contractId);
    }
}
