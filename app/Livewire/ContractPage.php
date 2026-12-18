<?php

namespace App\Livewire;

use App\Enums\ContractClosingOutcome;
use App\Enums\ContractReportKind;
use App\Enums\ContractReportStatus;
use App\Enums\ContractRestriction;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\ContractInstalment;
use App\Models\ContractAudit;
use App\Models\ContractProject;
use App\Models\ContractReceipt;
use App\Models\ContractReport;
use App\Models\GlBudgetLine;
use App\Models\GlCity;
use App\Models\GlProgram;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Contracts\ContractAuditTrail;
use App\Services\Contracts\ContractBudgets;
use App\Services\Contracts\ContractDeletion;
use App\Services\Contracts\ContractEntries;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\ContractFiles;
use App\Services\Contracts\ContractProjects;
use App\Services\Contracts\ContractReceipts;
use App\Services\Contracts\ContractWorkflow;
use App\Services\Ledger\Currencies;
use App\Services\Projects\ProjectAccess;
use App\Services\Treasury\DailyRates;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * One agreement (finance design of 2026-11-16), in tabs: its details, its split over projects (by amount, adding
 * up to the agreement; a new project is created here too), its expected instalments (some conditional), the reports owed to the donor, and its closing.
 * Approving it makes no voucher: the receipt voucher is made when an instalment's money arrives (ContractEntries).
 */
#[Layout('components.layouts.app')]
class ContractPage extends Component
{
    use WithFileUploads;

    /** `changes` lists the budget's changes (finance request of 2026-11-30). */
    private const TABS = ['details', 'projects', 'instalments', 'reports', 'closing', 'changes'];

    /** An old agreement kept for review has no instalments and no closing (finance request of 2026-11-30). */
    private const ARCHIVE_TABS = ['details', 'projects', 'reports', 'changes'];

    #[Locked]
    public int $contractId;

    #[Url]
    public string $tab = 'details';

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public bool $editingDetails = false;

    public string $title = '';

    public string $donorReference = '';

    public string $signedOn = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $amount = '';

    public string $fixedRate = '';

    public string $restriction = '';

    public string $status = '';

    public string $notes = '';

    public ?TemporaryUploadedFile $signedFile = null;

    public string $shareProject = '';

    public string $shareAmount = '';

    /** The share whose amount is being changed, or null (finance request of 2026-11-30). */
    #[Locked]
    public ?int $editingShare = null;

    public string $editShareAmount = '';

    /** @var array<string, string> project code => the program it is under ('' for none) */
    public array $projectPrograms = [];

    public string $newProgramAr = '';

    public string $newProgramEn = '';

    public string $newProjectCode = '';

    public string $newProjectName = '';

    public string $newProjectCity = '';

    public string $newProjectAmount = '';

    public string $instalmentDue = '';

    public string $instalmentAmount = '';

    public string $instalmentCondition = '';

    public bool $instalmentConditional = false;

    /** The instalment the form changes, or null while it adds one. */
    #[Locked]
    public ?int $editingInstalment = null;

    public string $receiptInstalment = '';

    public string $receiptAccount = '';

    public string $receiptDate = '';

    public string $receiptAmount = '';

    public string $receiptRate = '';

    public string $receiptFee = '';

    /** ContractEntries::FEE_TO_ORGANISATION or the key of a budget line of the agreement's projects. */
    public string $receiptFeeTo = ContractEntries::FEE_TO_ORGANISATION;

    /** @var array<string, string> project code => its part of the amount received */
    public array $receiptSplit = [];

    public string $reportKind = 'both';

    public string $reportFrom = '';

    public string $reportTo = '';

    public string $reportDue = '';

    public string $reportInstalment = '';

    public ?TemporaryUploadedFile $reportFile = null;

    public string $closingOutcome = '';

    public string $closingNote = '';

    public ?TemporaryUploadedFile $closingFile = null;

    public function mount(Contract $contract, ProjectAccess $access): void
    {
        $user = $this->user();
        abort_unless(Contract::query()->whereKey($contract->id)->visibleTo($access->limitedTo($user))->exists(), 404);
        $contract->refresh();
        $this->loadPrograms($contract);

        $this->contractId = $contract->id;

        if (! in_array($this->tab, $contract->isArchive() ? self::ARCHIVE_TABS : self::TABS, true)) {
            $this->tab = 'details';
        }
    }

    /**
     * Changes a project's share of the agreement (finance request of 2026-11-30): freely before approval; after it,
     * only by those who approve agreements, and written to the agreement's trail.
     */
    public function editShare(int $id): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless(! $contract->isApproved() || Gate::allows('screen', ['contracts', 'approve']), 403);
        $share = ContractProject::query()->where('contract_id', $contract->id)->findOrFail($id);
        $this->resetValidation();
        $this->editingShare = $share->id;
        $this->editShareAmount = (string) $share->amount;
    }

    public function cancelShare(): void
    {
        $this->editingShare = null;
        $this->resetValidation();
    }

    public function saveShare(ContractAuditTrail $trail): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless(! $contract->isApproved() || Gate::allows('screen', ['contracts', 'approve']), 403);
        $share = ContractProject::query()->where('contract_id', $contract->id)->findOrFail((int) $this->editingShare);
        $data = $this->validate(['editShareAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999']]);
        $before = (string) $share->amount;

        DB::transaction(function () use ($share, $data, $trail, $contract, $before): void {
            $share->update(['amount' => $data['editShareAmount']]);
            $trail->shareChanged($contract, $share->project_code, $before, (string) $share->refresh()->amount, $this->user());
        });

        $this->editingShare = null;
        $this->say(__('contracts.share_changed'));
    }

    /** Puts a project of the agreement under a program, or under none (finance request of 2026-11-30). */
    public function setProgram(string $projectCode, string $programId): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless($contract->projects()->where('project_code', $projectCode)->exists(), 404);
        $program = $programId === '' ? null : GlProgram::query()->findOrFail((int) $programId);
        GlProject::query()->whereKey($projectCode)->update(['program_id' => $program?->id]);
        $this->say(__('contracts.program_set'));
    }

    /** Choosing a program in a project's row puts the project under it. */
    public function updatedProjectPrograms(mixed $value, string $projectCode): void
    {
        $this->setProgram($projectCode, (string) $value);
    }

    private function loadPrograms(Contract $contract): void
    {
        $this->projectPrograms = Schema::hasColumn('gl_projects', 'program_id')
            ? GlProject::query()->whereIn('code', $contract->projects()->pluck('project_code'))->get(['code', 'program_id'])
                ->mapWithKeys(fn (GlProject $project): array => [$project->code => (string) ($project->program_id ?? '')])->all()
            : [];
    }

    /** Adds a program to choose from. */
    public function addProgram(): void
    {
        $this->authorizeChange();
        $data = $this->validate([
            'newProgramAr' => ['required', 'string', 'max:255'],
            'newProgramEn' => ['nullable', 'string', 'max:255'],
        ]);
        GlProgram::query()->create([
            'name_ar' => trim($data['newProgramAr']), 'name_en' => trim((string) $data['newProgramEn']) ?: trim($data['newProgramAr']),
            'status' => 'active', 'created_by' => (int) $this->user()->getKey(),
        ]);
        $this->reset('newProgramAr', 'newProgramEn');
        $this->say(__('contracts.program_added'));
    }

    public function editDetails(): void
    {
        $this->authorizeChange();

        $contract = $this->contract();
        $this->resetValidation();
        $this->title = $contract->title;
        $this->donorReference = (string) $contract->donor_reference;
        $this->signedOn = (string) $contract->signed_on?->format('Y-m-d');
        $this->startsOn = $contract->starts_on->format('Y-m-d');
        $this->endsOn = $contract->ends_on->format('Y-m-d');
        $this->amount = (string) $contract->amount;
        $this->fixedRate = (string) $contract->fixed_rate;
        $this->restriction = $contract->restriction->value;
        $this->status = $contract->status->value;
        $this->notes = (string) $contract->notes;
        $this->signedFile = null;
        $this->editingDetails = true;
    }

    public function cancelDetails(): void
    {
        $this->resetValidation();
        $this->editingDetails = false;
    }

    public function saveDetails(ContractFiles $files): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        $locked = $contract->isApproved();

        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'donorReference' => ['nullable', 'string', 'max:255'],
            'signedOn' => ['nullable', 'date'],
            'startsOn' => ['required', 'date'],
            'endsOn' => ['required', 'date', 'after_or_equal:startsOn'],
            'amount' => $locked ? [] : ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'fixedRate' => $locked ? [] : ['required', 'numeric', 'gt:0'],
            'restriction' => ['required', Rule::enum(ContractRestriction::class)],
            'status' => ['required', Rule::in([ContractStatus::Draft->value, ContractStatus::Signed->value, ContractStatus::Running->value, ContractStatus::Cancelled->value])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'signedFile' => ['nullable', ...ContractFiles::RULES],
        ]);

        $attributes = [
            'title' => trim($data['title']),
            'donor_reference' => trim((string) $data['donorReference']) ?: null,
            'signed_on' => $data['signedOn'] ?: null,
            'starts_on' => $data['startsOn'],
            'ends_on' => $data['endsOn'],
            'restriction' => $data['restriction'],
            'status' => $data['status'],
            'notes' => trim((string) $data['notes']) ?: null,
        ];

        if (! $locked) {
            $attributes['amount'] = $data['amount'];
            $attributes['fixed_rate'] = $contract->currency === 'USD' ? '1' : $data['fixedRate'];
        }

        if ($this->signedFile !== null) {
            $stored = $files->store($contract->id, $this->signedFile);
            $files->forget($contract->signed_file_path);
            $attributes['signed_file_path'] = $stored['path'];
            $attributes['signed_file_name'] = $stored['name'];
        }

        $contract->update($attributes);

        $this->signedFile = null;
        $this->editingDetails = false;
        $this->say(__('contracts.saved'));
    }

    /**
     * Deletes the agreement with its shares, instalments, reports, files and the projects made only for it, unless the
     * ledger already uses one of them; then the reasons are shown and nothing is deleted.
     */
    public function deleteAgreement(ContractDeletion $deletion): void
    {
        Gate::authorize('screen', ['contracts', 'delete']);
        $contract = $this->contract();

        try {
            $deletion->delete($contract, $this->user());
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;
            $this->notice = null;

            return;
        }

        session()->flash('agreement-notice', __('contracts.deleted', ['number' => $contract->number]));
        $this->skipRender();
        $this->redirectRoute('funding.agreements', navigate: true);
    }

    /** Approves the agreement. No voucher is made: the ledger hears of the agreement only when its money arrives. */
    public function approve(ContractWorkflow $workflow): void
    {
        Gate::authorize('screen', ['contracts', 'approve']);
        // An old agreement kept for review is never approved: it makes no voucher.
        abort_if($this->contract()->isArchive(), 403);

        try {
            $workflow->approve($this->contract(), $this->user());
            $this->say(__('contracts.approved'));
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;
            $this->notice = null;
        }
    }

    public function addShare(): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        if ($this->isLocked($contract)) {
            return;
        }

        $data = $this->validate([
            'shareProject' => ['required', Rule::exists('gl_projects', 'code'), Rule::unique('gl_contract_projects', 'project_code')->where('contract_id', $contract->id)],
            'shareAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ]);

        ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => $data['shareProject'], 'amount' => $data['shareAmount']]);

        $this->reset('shareProject', 'shareAmount');
        $this->say(__('contracts.share_added'));
    }

    /** A new ledger project created inside this agreement, with its share of the agreement. */
    public function createProject(ContractProjects $projects): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        if ($this->isLocked($contract)) {
            return;
        }

        $this->newProjectCode = ContractProjects::normalCode($this->newProjectCode);

        $data = $this->validate([
            'newProjectCode' => ['required', 'string', 'max:16', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('gl_projects', 'code')],
            'newProjectName' => ['required', 'string', 'max:255'],
            'newProjectCity' => ['nullable', Rule::in(GlCity::activeNames())],
            'newProjectAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ]);

        $projects->create($contract, [
            'code' => $data['newProjectCode'],
            'name' => $data['newProjectName'],
            'city' => $data['newProjectCity'] ?? null,
            'amount' => $data['newProjectAmount'],
        ]);

        $this->reset('newProjectCode', 'newProjectName', 'newProjectCity', 'newProjectAmount');
        $this->say(__('contracts.project_created'));
    }

    /** The Budget section changed a line: re-render, so the budget warning and the "needs matching" mark follow. */
    #[On('budget-changed')]
    public function refreshBudget(): void {}

    /**
     * Takes a project off the agreement (finance request of 2026-12-02), also after approval by those who approve
     * agreements, as long as no entry, request or salary split uses its budget: its unused budget lines go with it,
     * unless another agreement has the same project. Written to the agreement's trail.
     */
    public function removeShare(int $id, ContractBudgets $budgets, ContractAuditTrail $trail): void
    {
        $contract = $this->changeableAfterApproval();
        $share = ContractProject::query()->with('project')->where('contract_id', $contract->id)->findOrFail($id);
        $elsewhere = ContractProject::query()->where('project_code', $share->project_code)->where('contract_id', '!=', $contract->id)->exists();
        $lines = $elsewhere ? collect() : GlBudgetLine::query()->where('project_code', $share->project_code)->get();

        if ($lines->contains(fn (GlBudgetLine $line): bool => $budgets->isUsed($line))) {
            $this->problems = [__('contracts.share_remove_used', ['project' => $share->project_code])];
            $this->notice = null;

            return;
        }

        DB::transaction(function () use ($contract, $share, $lines, $trail): void {
            $trail->shareRemoved($contract, $share->project_code, (string) $share->project?->name, (string) $share->amount, $lines->count(), $this->user());
            GlBudgetLine::query()->whereKey($lines->pluck('key')->all())->delete();
            $share->delete();
        });

        $this->editingShare = null;
        $this->say(trans_choice('contracts.share_removed_with_lines', $lines->count(), ['count' => $lines->count()]));
    }

    public function addInstalment(): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_if($contract->isArchive(), 403);
        if ($this->isLocked($contract)) {
            return;
        }

        $data = $this->validate([
            'instalmentDue' => ['required', 'date'],
            'instalmentAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'instalmentCondition' => [$this->instalmentConditional ? 'required' : 'nullable', 'string', 'max:255'],
            'instalmentConditional' => ['boolean'],
        ]);

        $values = [
            'due_on' => $data['instalmentDue'],
            'amount' => $data['instalmentAmount'],
            'condition' => trim((string) $data['instalmentCondition']) ?: null,
            'is_conditional' => $data['instalmentConditional'],
        ];

        if ($this->editingInstalment !== null) {
            $contract->instalments()->whereKey($this->editingInstalment)->firstOrFail()->update($values);
            $this->cancelInstalmentEdit();
            $this->say(__('contracts.instalment_saved'));

            return;
        }

        ContractInstalment::query()->create($values + [
            'contract_id' => $contract->id,
            'number' => (int) $contract->instalments()->max('number') + 1,
        ]);

        $this->reset('instalmentDue', 'instalmentAmount', 'instalmentCondition', 'instalmentConditional');
        $this->say(__('contracts.instalment_added'));
    }

    /** Fills the form with an instalment, to change it (finance request of 2026-11-20), while the agreement is not approved. */
    public function editInstalment(int $id): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        if ($this->isLocked($contract)) {
            return;
        }

        $instalment = $contract->instalments()->whereKey($id)->firstOrFail();
        $this->editingInstalment = $instalment->id;
        $this->instalmentDue = $instalment->due_on->toDateString();
        $this->instalmentAmount = (string) $instalment->amount;
        $this->instalmentCondition = (string) $instalment->condition;
        $this->instalmentConditional = $instalment->is_conditional;
        $this->resetValidation();
    }

    public function cancelInstalmentEdit(): void
    {
        $this->reset('editingInstalment', 'instalmentDue', 'instalmentAmount', 'instalmentCondition', 'instalmentConditional');
        $this->resetValidation();
    }

    /** The Excel tools saved instalments: show them with their message. */
    #[On('excel-imported')]
    public function excelImported(string $message): void
    {
        $this->say($message);
    }

    /**
     * Deletes an instalment (finance request of 2026-12-02), also after approval by those who approve agreements, as
     * long as no receipt is linked to it (unlink the receipts first). The others are numbered again in order.
     */
    public function removeInstalment(int $id, ContractAuditTrail $trail): void
    {
        $contract = $this->changeableAfterApproval();
        $instalment = ContractInstalment::query()->where('contract_id', $contract->id)->findOrFail($id);

        if (ContractReceipt::query()->where('instalment_id', $instalment->id)->exists()) {
            $this->problems = [__('contracts.instalment_remove_received', ['number' => $instalment->number])];
            $this->notice = null;

            return;
        }

        DB::transaction(function () use ($contract, $instalment, $trail): void {
            $trail->instalmentRemoved($contract, $instalment, $this->user());
            $instalment->delete();

            foreach ($contract->instalments()->orderBy('number')->get() as $index => $left) {
                $left->update(['number' => $index + 1]);
            }
        });

        if ($this->editingInstalment === $id) {
            $this->cancelInstalmentEdit();
        }

        $this->say(__('contracts.instalment_removed'));
    }

    /** The agreement, while its projects and instalments may be deleted: by its preparers, after approval by its approvers. */
    private function changeableAfterApproval(): Contract
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless(! $contract->isApproved() || Gate::allows('screen', ['contracts', 'approve']), 403);

        return $contract;
    }

    /** Choosing an instalment proposes what it still needs, split over the projects by their shares. */
    public function updatedReceiptInstalment(ContractEntries $entries): void
    {
        $contract = $this->contract();
        $instalment = $this->receiptInstalment !== '' ? $contract->instalments()->find((int) $this->receiptInstalment) : null;

        if ($instalment === null) {
            return;
        }

        $this->receiptAmount = $entries->remaining($instalment);
        $this->receiptSplit = $entries->splitByShare($contract, $this->receiptAmount);
        $this->receiptDate = $this->receiptDate !== '' ? $this->receiptDate : CarbonImmutable::today()->toDateString();
    }

    /** A new amount is split again over the projects by their shares; the parts can still be changed by hand. */
    public function updatedReceiptAmount(ContractEntries $entries): void
    {
        if (is_numeric($this->receiptAmount) && (float) $this->receiptAmount > 0) {
            $this->receiptSplit = $entries->splitByShare($this->contract(), bcadd($this->receiptAmount, '0', 2));
        }
    }

    /**
     * Into a bank in the agreement currency, the rate proposed is the day's approved one (what the money is valued at
     * while it stays there); into the transfer company it is the rate obtained, so it is left to type.
     */
    public function updatedReceiptAccount(ContractEntries $entries, DailyRates $rates): void
    {
        $contract = $this->contract();
        $destination = $entries->destinations($contract)[$this->receiptAccount] ?? null;

        if ($contract->currency === Currencies::BASE || $destination === null) {
            return;
        }

        $daily = $destination['currency'] === $contract->currency
            ? $rates->rateFor($contract->currency, preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->receiptDate) === 1 ? CarbonImmutable::parse($this->receiptDate) : CarbonImmutable::today())
            : null;

        $this->receiptRate = $daily !== null ? rtrim(rtrim((string) $daily->rate, '0'), '.') : '';
    }

    /** A bank receipt shows the approved rate of the day it is dated. */
    public function updatedReceiptDate(ContractEntries $entries, DailyRates $rates): void
    {
        $this->updatedReceiptAccount($entries, $rates);
    }

    /** Money arrived for an instalment: prepares its receipt voucher (pending approval) and links it to the instalment. */
    public function receiveInstalment(ContractEntries $entries): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_if($contract->isArchive(), 403);
        $destination = $entries->destinations($contract)[$this->receiptAccount] ?? null;
        // Into a bank in the agreement's currency the day's approved rate is taken; only a conversion asks for its rate.
        $foreign = $contract->currency !== Currencies::BASE && ($destination === null || $destination['currency'] !== $contract->currency);

        $data = $this->validate([
            'receiptInstalment' => ['required', Rule::exists('gl_contract_instalments', 'id')->where('contract_id', $contract->id)],
            'receiptAccount' => ['required', 'string', 'max:10'],
            'receiptDate' => ['required', 'date'],
            'receiptAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'receiptRate' => $foreign ? ['required', 'numeric', 'gt:0'] : ['nullable'],
            'receiptFee' => ['nullable', 'numeric', 'min:0'],
            'receiptFeeTo' => ['required', 'string', 'max:255'],
            'receiptSplit' => ['required', 'array'],
            'receiptSplit.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $voucher = $entries->receive(
                $contract,
                ContractInstalment::query()->findOrFail((int) $data['receiptInstalment']),
                $data['receiptAccount'],
                CarbonImmutable::parse($data['receiptDate']),
                bcadd((string) $data['receiptAmount'], '0', 2),
                $foreign ? bcadd((string) $data['receiptRate'], '0', 6) : '1',
                bcadd((string) ($data['receiptFee'] ?: '0'), '0', 2),
                $data['receiptFeeTo'],
                array_map(fn (mixed $part): string => bcadd((string) ($part ?: '0'), '0', 2), $data['receiptSplit']),
                $this->user(),
            );
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;
            $this->notice = null;

            return;
        }

        $this->reset('receiptInstalment', 'receiptAccount', 'receiptDate', 'receiptAmount', 'receiptRate', 'receiptFee', 'receiptFeeTo', 'receiptSplit');
        $this->say(__('contracts.receipt_prepared', ['voucher' => $voucher->id]));
    }

    /** The condition of a conditional instalment is met today. No voucher is made: that waits for the money. */
    public function markConditionMet(int $id): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless($contract->isApproved() && $contract->isOpen(), 403);

        $instalment = ContractInstalment::query()->where('contract_id', $contract->id)->whereKey($id)->firstOrFail();

        if ($instalment->is_conditional && $instalment->condition_met_on === null) {
            $instalment->update(['condition_met_on' => CarbonImmutable::today()->toDateString()]);
            $this->say(__('contracts.condition_met', ['number' => $instalment->number]));
        }
    }

    public function addReport(ContractFiles $files): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        abort_unless($contract->isOpen(), 403);

        $data = $this->validate([
            'reportKind' => ['required', Rule::enum(ContractReportKind::class)],
            'reportFrom' => ['required', 'date'],
            'reportTo' => ['required', 'date', 'after_or_equal:reportFrom'],
            'reportDue' => ['required', 'date'],
            'reportInstalment' => ['nullable', Rule::exists('gl_contract_instalments', 'id')->where('contract_id', $contract->id)],
            'reportFile' => ['nullable', ...ContractFiles::RULES],
        ]);

        $stored = $this->reportFile !== null ? $files->store($contract->id, $this->reportFile) : null;

        ContractReport::query()->create([
            'contract_id' => $contract->id,
            'kind' => $data['reportKind'],
            'period_from' => $data['reportFrom'],
            'period_to' => $data['reportTo'],
            'due_on' => $data['reportDue'],
            'status' => $stored !== null ? ContractReportStatus::Sent->value : ContractReportStatus::NotSent->value,
            'sent_on' => $stored !== null ? CarbonImmutable::today()->toDateString() : null,
            'file_path' => $stored['path'] ?? null,
            'file_name' => $stored['name'] ?? null,
            'instalment_id' => $data['reportInstalment'] !== '' ? (int) $data['reportInstalment'] : null,
        ]);

        $this->reset('reportFrom', 'reportTo', 'reportDue', 'reportInstalment', 'reportFile');
        $this->reportKind = ContractReportKind::Both->value;
        $this->say(__('contracts.report_added'));
    }

    public function setReportStatus(int $id, string $status): void
    {
        $this->authorizeChange();
        $contract = $this->contract();
        $next = ContractReportStatus::tryFrom($status);
        abort_if($next === null, 422);

        $report = ContractReport::query()->where('contract_id', $contract->id)->whereKey($id)->firstOrFail();
        $report->update([
            'status' => $next->value,
            'sent_on' => $next === ContractReportStatus::NotSent ? null : ($report->sent_on?->toDateString() ?? CarbonImmutable::today()->toDateString()),
        ]);

        $this->say(__('contracts.report_saved'));
    }

    public function removeReport(int $id, ContractFiles $files): void
    {
        $this->authorizeChange();
        $contract = $this->contract();

        $report = ContractReport::query()->where('contract_id', $contract->id)->whereKey($id)->firstOrFail();
        $files->forget($report->file_path);
        $report->delete();

        $this->say(__('contracts.report_removed'));
    }

    public function requestClosing(ContractWorkflow $workflow, ContractFiles $files): void
    {
        $this->authorizeChange();
        $contract = $this->contract();

        $data = $this->validate([
            'closingOutcome' => ['required', Rule::enum(ContractClosingOutcome::class)],
            'closingNote' => ['required', 'string', 'max:2000'],
            'closingFile' => ['required', ...ContractFiles::RULES],
        ]);

        try {
            $stored = $files->store($contract->id, $this->closingFile);
            $workflow->requestClosing($contract, ContractClosingOutcome::from($data['closingOutcome']), trim($data['closingNote']), $stored['path'], $stored['name'], $this->user());
        } catch (ContractException $refused) {
            $files->forget($stored['path'] ?? null);
            $this->problems = $refused->problems;

            return;
        }

        $this->reset('closingOutcome', 'closingNote', 'closingFile');
        $this->say(__('contracts.closing_sent'));
    }

    public function approveClosing(ContractWorkflow $workflow): void
    {
        Gate::authorize('screen', ['contracts', 'approve']);

        try {
            $workflow->approveClosing($this->contract(), $this->user());
            $this->say(__('contracts.closing_approved'));
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;
        }
    }

    public function render(Currencies $currencies, ContractWorkflow $workflow, ContractBudgets $budgets, ContractReceipts $receipts, ContractEntries $entries): View
    {
        $contract = $this->contract()->load(['donor', 'projects.project', 'instalments', 'reports.instalment']);
        $budgetWarnings = array_map(fn (array $row): string => __('contracts.budget_mismatch', $row), $budgets->mismatches($contract));
        $today = CarbonImmutable::today();
        $toUsd = fn (string $amount): string => $currencies->toUsd($contract->currency, $amount, (string) $contract->fixed_rate);
        $user = $this->user();
        $canChange = Gate::allows('screen', ['contracts', 'edit']) && $contract->isOpen();
        $received = $receipts->status($contract);

        $sharesTotal = $this->sum($contract->projects->pluck('amount')->all());
        $instalmentsTotal = $this->sum($contract->instalments->pluck('amount')->all());
        $recognised = $this->sum($contract->instalments->filter->isRecognised()->pluck('amount')->all());
        // Late: past its due date, its condition not met, and not fully received.
        $late = $contract->instalments->filter(fn (ContractInstalment $instalment) => $instalment->daysLate($today) > 0 && ! $instalment->isRecognised()
            && ($received[$instalment->id]['state'] ?? 'none') !== 'full');
        $nextReport = $contract->reports->first(fn (ContractReport $report) => $report->status !== ContractReportStatus::Accepted && $report->due_on->gte($today));

        // A project just added to the agreement gets its program choice too.
        if (array_diff($contract->projects->pluck('project_code')->all(), array_keys($this->projectPrograms)) !== []) {
            $this->loadPrograms($contract);
        }

        $changes = $this->tab === 'changes' ? app(ContractAuditTrail::class)->latest($contract, limit: 500, actions: ContractAudit::BUDGET_ACTIONS) : collect();

        return view('livewire.contract-page', [
            'contract' => $contract,
            'hasBudgetVersions' => Schema::hasTable('gl_budget_versions'),
            'tabs' => array_map(fn (string $key) => ['key' => $key, 'label' => __('contracts.tab_'.$key)], $contract->isArchive() ? self::ARCHIVE_TABS : self::TABS),
            'changes' => $changes,
            'changePeople' => User::query()->whereIn('ID', $changes->pluck('changed_by')->unique()->all())->get()->mapWithKeys(fn (User $person): array => [(int) $person->getKey() => $person->username])->all(),
            'programs' => Schema::hasColumn('gl_projects', 'program_id') ? GlProgram::query()->orderBy('name_ar')->get() : collect(),
            'canEditShares' => $canChange && (! $contract->isApproved() || Gate::allows('screen', ['contracts', 'approve'])),
            // Projects and instalments can be deleted also after approval, by those who approve (2026-12-02).
            'canRemove' => $canChange && (! $contract->isApproved() || Gate::allows('screen', ['contracts', 'approve'])),
            'today' => $today,
            'sharesTotal' => $sharesTotal,
            'sharesBalanced' => bccomp($sharesTotal, (string) $contract->amount, 2) === 0,
            'instalmentsTotal' => $instalmentsTotal,
            'instalmentsBalanced' => bccomp($instalmentsTotal, (string) $contract->amount, 2) === 0,
            'recognised' => $recognised,
            'lateCount' => $late->count(),
            'nextReport' => $nextReport,
            'kpi' => [
                'value' => number_format((float) $contract->amount, 2),
                'value_usd' => number_format((float) $toUsd((string) $contract->amount), 2),
                'income' => number_format((float) $recognised, 2),
                'received' => number_format((float) $this->sum(array_column($received, 'received')), 2),
            ],
            'received' => $received,
            'canReceive' => $canChange && $contract->isApproved() && ! $contract->isArchive(),
            'destinations' => $canChange && $contract->isApproved() && $this->tab === 'instalments' ? $entries->destinations($contract) : [],
            'feeBudgetLines' => $canChange && $contract->isApproved() && $this->tab === 'instalments' ? $entries->feeBudgetLines($contract) : [],
            'shareUsd' => $contract->projects->mapWithKeys(fn (ContractProject $share) => [$share->id => $toUsd((string) $share->amount)]),
            'sharePercent' => $contract->projects->mapWithKeys(fn (ContractProject $share) => [$share->id => bccomp((string) $contract->amount, '0', 2) === 1
                ? bcdiv(bcmul((string) $share->amount, '100', 6), (string) $contract->amount, 2)
                : '0.00']),
            'projects' => GlProject::query()->inUse()->whereNotIn('code', $contract->projects->pluck('project_code'))->orderBy('code')->get(['code', 'name']),
            'cities' => GlCity::query()->where('is_active', true)->orderBy('name')->get(),
            'canChange' => $canChange,
            'canChangeMoney' => $canChange && ! $contract->isApproved(),
            'canApprove' => ! $contract->isArchive() && $contract->isOpen() && ! $contract->isApproved() && Gate::allows('screen', ['contracts', 'approve']),
            'approvalProblems' => $contract->isApproved() || $contract->isArchive() ? [] : $workflow->problemsBeforeApproval($contract),
            'budgetWarnings' => $budgetWarnings,
            'canDelete' => Gate::allows('screen', ['contracts', 'delete']),
            'needsMatching' => $contract->isApproved() && $contract->isOpen() && $budgetWarnings !== [],
            'canRequestClosing' => $canChange && $contract->isApproved() && ! $contract->isClosingRequested(),
            'nextClosingStep' => $workflow->nextClosingStep($contract),
            'canApproveClosing' => Gate::allows('screen', ['contracts', 'approve']) && $workflow->canApproveClosing($contract, $user),
            'restrictions' => ContractRestriction::cases(),
            'statuses' => [ContractStatus::Draft, ContractStatus::Signed, ContractStatus::Running, ContractStatus::Cancelled],
            'reportKinds' => ContractReportKind::cases(),
            'reportStatuses' => ContractReportStatus::cases(),
            'outcomes' => ContractClosingOutcome::cases(),
            'reminderDays' => ContractReport::REMINDER_DAYS,
            'people' => User::query()->whereIn('ID', array_filter([$contract->created_by, $contract->approved_by, $contract->closing_requested_by, $contract->closing_fm_by, $contract->closing_gm_by]))->get()->mapWithKeys(fn (User $person) => [$person->getKey() => $person->username]),
        ]);
    }

    private function contract(): Contract
    {
        return Contract::query()->findOrFail($this->contractId);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function authorizeChange(): void
    {
        Gate::authorize('screen', ['contracts', 'edit']);
        abort_unless($this->contract()->isOpen(), 403);
    }

    /** Once approved, the project shares and the instalments are fixed: says so and returns true. */
    private function isLocked(Contract $contract): bool
    {
        if (! $contract->isApproved()) {
            return false;
        }

        $this->problems = [__('contracts.problem_locked')];
        $this->notice = null;

        return true;
    }

    private function say(string $message): void
    {
        $this->problems = [];
        $this->notice = $message;
    }

    /**
     * @param  array<int, mixed>  $amounts
     * @return numeric-string
     */
    private function sum(array $amounts): string
    {
        return array_reduce($amounts, fn (string $total, mixed $amount): string => bcadd($total, (string) $amount, 2), '0.00');
    }
}
