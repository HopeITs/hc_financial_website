<?php

namespace App\Livewire;

use App\Models\BudgetVersion;
use App\Models\Contract;
use App\Models\GlBudgetLine;
use App\Models\User;
use App\Services\Budget\BudgetDecisionException;
use App\Services\Budget\BudgetVersions;
use App\Services\Contracts\ContractFiles;
use App\Services\Projects\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The versions of an agreement's budget, under its budget in the Projects tab (finance decision of 2026-11-16):
 * save the original, then each revision with its reason and the donor's written approval; the Financial Manager
 * approves each one. A table puts the original, the latest approved version and today's budget side by side.
 */
class BudgetVersionsPanel extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $contractId;

    public string $reason = '';

    public ?TemporaryUploadedFile $donorApproval = null;

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function mount(int $contractId, ProjectAccess $access): void
    {
        Gate::authorize('screen', ['contracts', 'view']);
        abort_unless(Contract::query()->whereKey($contractId)->visibleTo($access->limitedTo($this->user()))->exists(), 404);

        $this->contractId = $contractId;
    }

    public function saveVersion(BudgetVersions $versions): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);
        $contract = $this->contract();
        abort_unless($contract->isOpen(), 403);

        $this->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
            'donorApproval' => ['nullable', ...ContractFiles::RULES],
        ]);

        try {
            $version = $versions->save($contract, $this->user(), $this->reason, $this->donorApproval);
        } catch (BudgetDecisionException $refused) {
            $this->problems = [$refused->getMessage()];
            $this->notice = null;

            return;
        }

        $this->reset('reason', 'donorApproval', 'problems');
        $this->notice = $version->isOriginal() ? __('budget.original_saved') : __('budget.revision_saved', ['number' => $version->number - 1]);
    }

    public function approve(int $id, BudgetVersions $versions): void
    {
        Gate::authorize('screen', ['contracts', 'approve']);

        try {
            $versions->approve($this->version($id), $this->user());
        } catch (BudgetDecisionException $refused) {
            $this->problems = [$refused->getMessage()];
            $this->notice = null;

            return;
        }

        $this->problems = [];
        $this->notice = __('budget.version_approved');
    }

    public function withdraw(int $id, BudgetVersions $versions): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);

        try {
            $versions->withdraw($this->version($id));
        } catch (BudgetDecisionException $refused) {
            $this->problems = [$refused->getMessage()];

            return;
        }

        $this->problems = [];
        $this->notice = __('budget.version_withdrawn');
    }

    /** The budget lines changed in the panel beside this one. */
    #[On('budget-changed')]
    public function refreshAfterBudgetChange(): void {}

    public function render(BudgetVersions $versions): View
    {
        $contract = $this->contract();
        $list = BudgetVersion::query()->where('contract_id', $contract->id)->orderBy('number')->get();
        $compare = $versions->compare($contract);
        $lines = GlBudgetLine::query()->whereIn('project_code', $contract->projects()->pluck('project_code'))->orderBy('project_code')->orderBy('name')->get();
        $waiting = $list->first(fn (BudgetVersion $version): bool => ! $version->isApproved());
        $people = User::query()->whereIn('ID', $list->pluck('created_by')->merge($list->pluck('approved_by'))->filter()->unique()->all())
            ->get()->mapWithKeys(fn (User $person): array => [$person->getKey() => $person->username]);

        return view('livewire.budget-versions-panel', [
            'contract' => $contract,
            'versions' => $list,
            'compare' => $compare,
            'lines' => $lines,
            'removedKeys' => array_values(array_diff(array_keys($compare['approved']), $lines->pluck('key')->all())),
            'changed' => $versions->differsFromLatest($contract),
            'waiting' => $waiting,
            'isFirst' => $list->isEmpty(),
            'people' => $people,
            'canSave' => $contract->isOpen() && $waiting === null && Gate::allows('screen', ['contracts', 'edit']) && $lines->isNotEmpty(),
            'canApprove' => Gate::allows('screen', ['contracts', 'approve']),
            'canWithdraw' => Gate::allows('screen', ['contracts', 'edit']),
        ]);
    }

    private function contract(): Contract
    {
        return Contract::query()->findOrFail($this->contractId);
    }

    private function version(int $id): BudgetVersion
    {
        return BudgetVersion::query()->where('contract_id', $this->contractId)->whereKey($id)->firstOrFail();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
