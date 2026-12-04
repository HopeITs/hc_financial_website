<?php

namespace App\Livewire;

use App\Models\Contract;
use App\Models\Donor;
use App\Models\User;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\TrackingAgreements;
use App\Services\Projects\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Agreements from HC Tracking (finance request of 2026-12-01), on the agreements page: Tracking's funding agreements,
 * each imported here as a draft with its instalments. The person chooses the donor here (the one with the same name is
 * proposed) and, for an agreement not in dollars, its fixed rate. An agreement already entered here is linked to its
 * counterpart instead (2026-12-04), so the employees' projects can be found through it; a link can be undone.
 */
class TrackingImport extends Component
{
    public bool $open = false;

    public string $search = '';

    /** @var array<int|string, string> Tracking agreement id => donor id here */
    public array $donorFor = [];

    /** @var array<int|string, string> Tracking agreement id => fixed rate */
    public array $rateFor = [];

    /** @var array<int|string, bool> Tracking agreement id => import as an old agreement kept for review */
    public array $archiveFor = [];

    /** @var array<int|string, string> Tracking agreement id => the agreement here to link it to */
    public array $linkFor = [];

    /** @var list<string> */
    public array $problems = [];

    public string $notice = '';

    public function toggle(): void
    {
        Gate::authorize('screen', ['contracts', 'create']);
        $this->open = ! $this->open;
        $this->problems = [];
    }

    public function import(TrackingAgreements $tracking, int $id): void
    {
        Gate::authorize('screen', ['contracts', 'create']);
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        try {
            $contract = $tracking->import($id, (int) ($this->donorFor[$id] ?? 0), $this->rateFor[$id] ?? null, (bool) ($this->archiveFor[$id] ?? false), $user);
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;

            return;
        }

        session()->flash('agreement-notice', __('tracking.imported', ['number' => $contract->number]));
        $this->redirectRoute('funding.agreements.show', ['contract' => $contract->id], navigate: true);
    }

    /**
     * Links an agreement already entered here to this one of Tracking (finance report of 2026-12-04), instead of
     * importing it a second time.
     */
    public function link(TrackingAgreements $tracking, int $id): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);
        $this->problems = [];
        $chosen = (int) ($this->linkFor[$id] ?? 0);

        // Only an agreement the person may see can be linked.
        if (! $this->visible()->whereKey($chosen)->exists()) {
            $this->problems = [__('tracking.choose_contract')];

            return;
        }

        try {
            $contract = $tracking->linkExisting($id, $chosen);
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;

            return;
        }

        unset($this->linkFor[$id]);
        $this->notice = __('tracking.linked_done', ['number' => $contract->number]);
    }

    public function unlink(TrackingAgreements $tracking, int $contractId): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);
        $contract = $this->visible()->findOrFail($contractId);
        $tracking->unlink($contract);
        $this->problems = [];
        $this->notice = __('tracking.unlinked', ['number' => $contract->number]);
    }

    public function render(TrackingAgreements $tracking): View
    {
        $available = $this->open && $tracking->isAvailable();
        $agreements = $available ? $tracking->agreements($this->search) : [];

        foreach ($agreements as $agreement) {
            if (! isset($this->donorFor[$agreement['id']]) && $agreement['contract_id'] === null) {
                $this->donorFor[$agreement['id']] = (string) ($tracking->matchingDonor($agreement['donor']) ?? '');
            }
        }

        return view('livewire.tracking-import', [
            'available' => $available,
            'agreements' => $agreements,
            'donors' => $available ? Donor::query()->active()->orderBy('code')->get() : collect(),
            'canCreate' => Gate::allows('screen', ['contracts', 'create']),
            'canEdit' => Gate::allows('screen', ['contracts', 'edit']),
            // The agreements here not yet linked, to link one instead of importing it again.
            'unlinked' => $available && Gate::allows('screen', ['contracts', 'edit'])
                ? $this->visible()->whereNull('tracking_agreement_id')->orderByDesc('starts_on')->get(['id', 'number', 'title'])
                : collect(),
        ]);
    }

    /** @return Builder<Contract> the agreements here the person may see */
    private function visible(): Builder
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return Contract::query()->visibleTo(app(ProjectAccess::class)->limitedTo($user));
    }
}
