<?php

namespace App\Livewire;

use App\Models\Donor;
use App\Models\User;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\TrackingAgreements;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Agreements from HC Tracking (finance request of 2026-12-01), on the agreements page: Tracking's funding agreements,
 * each imported here as a draft with its instalments. The person chooses the donor here (the one with the same name is
 * proposed) and, for an agreement not in dollars, its fixed rate.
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

    /** @var list<string> */
    public array $problems = [];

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
        ]);
    }
}
