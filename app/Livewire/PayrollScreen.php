<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Livewire\Concerns\SignsPapers;
use App\Models\Contract;
use App\Models\GlProject;
use App\Models\Payroll;
use App\Models\PayrollLine;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use App\Services\Entries\CashVouchers;
use App\Services\Ledger\LedgerRuleException;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\HrProjects;
use App\Services\Payroll\HrStaff;
use App\Services\Payroll\Payrolls;
use App\Services\Signatures\SignedPapers;
use App\Support\DataLinks;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The monthly payroll (finance request of 2026-11-24): the staff register with each contract's salary, and each
 * project's payroll for a month: absences and unpaid leave, bonuses and other deductions, the Financial Manager's rate
 * and approval, the payment voucher, and the payroll summary and payslips to print.
 */
#[Layout('components.layouts.app')]
class PayrollScreen extends Component
{
    use SignsPapers;

    /** `payrolls`, `staff`, or `splits` (the salary split, for those who may see it). */
    #[Url]
    public string $tab = 'payrolls';

    /** The open payroll's id, or ''. */
    #[Url(as: 'payroll')]
    public string $open = '';

    /** @var array<string, string> the form of a new payroll */
    public array $start = [];

    /** @var array<int|string, array<string, string>> each line's adjustment, unpaid days, other deductions and notes */
    public array $edits = [];

    public string $rate = '';

    public string $returnReason = '';

    public string $payAccount = '';

    public string $payDate = '';

    /** The staff member being changed, `new`, or ''. */
    public string $staffEditing = '';

    /** @var array<string, string> */
    public array $staff = [];

    /*
     * The staff list's search, filters, order and grouping (finance request of 2026-12-02). Kept in the address, so a
     * reload or a shared link shows the same list.
     */
    #[Url(as: 'q', except: '')]
    public string $staffSearch = '';

    #[Url(as: 'project', except: '')]
    public string $staffProject = '';

    /** `active`, `inactive` or '' for both. */
    #[Url(as: 'state', except: '')]
    public string $staffState = '';

    /** `hr`, `here` (entered in finance) or '' for both. */
    #[Url(as: 'source', except: '')]
    public string $staffSource = '';

    #[Url(as: 'currency', except: '')]
    public string $staffCurrency = '';

    /** `name`, `employee_id`, `project`, `position`, `basic_pay` or `contract_ends_on`. */
    #[Url(as: 'sort', except: 'name')]
    public string $staffSort = 'name';

    #[Url(as: 'dir', except: 'asc')]
    public string $staffDir = 'asc';

    /** '' (no groups), `project`, `position`, `currency`, `state` or `source`. */
    #[Url(as: 'group', except: '')]
    public string $staffGroup = '';

    public const STAFF_SORTS = ['name', 'employee_id', 'project', 'position', 'basic_pay', 'contract_ends_on'];

    public const STAFF_GROUPS = ['project', 'position', 'currency', 'state', 'source'];

    /** Orders the list by a column; the same column again turns the order around. */
    public function sortStaff(string $column): void
    {
        if (! in_array($column, self::STAFF_SORTS, true)) {
            return;
        }

        $this->staffDir = $this->staffSort === $column && $this->staffDir === 'asc' ? 'desc' : 'asc';
        $this->staffSort = $column;
    }

    public function clearStaffFilters(): void
    {
        $this->reset('staffSearch', 'staffProject', 'staffState', 'staffSource', 'staffCurrency', 'staffSort', 'staffDir', 'staffGroup');
    }

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    public function mount(): void
    {
        $this->start = ['project' => '', 'month' => CarbonImmutable::today()->format('Y-m'), 'currency' => 'SYP'];
        $this->payDate = CarbonImmutable::today()->toDateString();

        if ($this->tab === 'staff') {
            app(HrStaff::class)->syncIfStale();
        }

        $found = ctype_digit($this->open) ? Payroll::query()->find((int) $this->open) : null;
        if ($found !== null) {
            $this->load($found);
        } else {
            $this->open = '';
        }
    }

    public function openPayroll(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Create);

        $this->attempt(function () use ($payrolls): void {
            $payroll = $payrolls->open($this->user(), $this->start['project'] ?? '', $this->start['month'] ?? '', $this->start['currency'] ?? '');
            $this->load($payroll);
            $this->notice = __('payroll.opened');
        });
    }

    public function select(int $id): void
    {
        $this->clearFeedback();
        $this->load(Payroll::query()->findOrFail($id));
    }

    public function closePayroll(): void
    {
        $this->open = '';
        $this->edits = [];
        $this->clearFeedback();
    }

    /** Saves every line's changes. */
    public function saveLines(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Edit);

        $this->attempt(function () use ($payrolls): void {
            $payroll = $this->current();
            $problems = [];

            foreach ($payroll->lines()->get() as $line) {
                try {
                    $payrolls->updateLine($payroll, $line, $this->edits[$line->id] ?? []);
                } catch (PayrollException $refused) {
                    $problems = [...$problems, ...$refused->problems];
                }
            }

            if ($problems !== []) {
                throw new PayrollException($problems);
            }

            $this->load($payroll);
            $this->notice = __('payroll.saved');
        });
    }

    public function addStaff(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Edit);
        $added = $payrolls->addStaff($this->current());
        $this->load($this->current());
        $this->notice = trans_choice('payroll.staff_added', $added, ['count' => $added]);
    }

    public function removeLine(Payrolls $payrolls, int $lineId): void
    {
        $this->guard(ScreenAction::Edit);

        $this->attempt(function () use ($payrolls, $lineId): void {
            $payroll = $this->current();
            $payrolls->removeLine($payroll, PayrollLine::query()->where('payroll_id', $payroll->id)->findOrFail($lineId));
            $this->load($payroll);
        });
    }

    public function applyRate(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Edit);

        $this->attempt(function () use ($payrolls): void {
            $this->load($payrolls->setRate($this->current(), $this->rate));
            $this->notice = __('payroll.rate_set');
        });
    }

    public function submit(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Edit);

        $this->attempt(function () use ($payrolls): void {
            $this->load($payrolls->submit($this->current()));
            $this->notice = __('payroll.submitted');
        });
    }

    public function approve(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Approve);

        $this->attempt(function () use ($payrolls): void {
            $refused = $this->pinProblems();
            if ($refused !== []) {
                throw new PayrollException($refused);
            }

            $payroll = $payrolls->approve($this->user(), $this->current());
            $this->signApproved(SignedPapers::PAYROLL, (string) $payroll->id);
            $this->load($payroll);
            $this->notice = __('payroll.approved');
        });
    }

    /** The person signs their own box of the payroll with their PIN: the one who prepared it, or who approved it. */
    public function signPaper(): void
    {
        $this->guard(ScreenAction::View);
        $this->clearFeedback();
        $this->problems = $this->signWithPin(SignedPapers::PAYROLL, (string) $this->current()->id);
        $this->notice = $this->problems === [] ? __('signatures.signed_notice') : null;
    }

    public function returnPayroll(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Approve);

        $this->attempt(function () use ($payrolls): void {
            $this->load($payrolls->returnForChanges($this->user(), $this->current(), $this->returnReason));
            $this->notice = __('payroll.returned');
        });
    }

    public function pay(Payrolls $payrolls): void
    {
        abort_unless($this->user()->canOnScreen('payroll', ScreenAction::Create), 403);

        $this->attempt(function () use ($payrolls): void {
            $voucher = $payrolls->pay($this->user(), $this->current(), $this->payAccount, $this->payDate);
            $this->load($this->current());
            $this->notice = __('payroll.paid', ['voucher' => $voucher->id]);
        });
    }

    public function deletePayroll(Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Delete);

        $this->attempt(function () use ($payrolls): void {
            $payrolls->delete($this->current());
            $this->open = '';
            $this->notice = __('payroll.deleted');
        });
    }

    /** The Excel tools saved staff or a payroll's changes: show them with their message. */
    #[On('excel-imported')]
    public function excelImported(string $message): void
    {
        if (ctype_digit($this->open) && ($payroll = Payroll::query()->find((int) $this->open)) !== null) {
            $this->load($payroll);
        }

        $this->clearFeedback();
        $this->notice = $message;
    }

    public function newStaff(): void
    {
        $this->guard(ScreenAction::Create);
        $this->staffEditing = 'new';
        $this->staff = ['employee_id' => '', 'name' => '', 'position' => '', 'project' => '', 'basic_pay' => '', 'currency' => 'USD', 'active' => '1'];
        $this->clearFeedback();
    }

    public function editStaff(int $id): void
    {
        $this->guard(ScreenAction::Edit);
        $member = StaffMember::query()->findOrFail($id);
        $this->staffEditing = (string) $member->id;
        $this->staff = [
            'employee_id' => (string) $member->employee_id, 'name' => $member->name, 'position' => (string) $member->position,
            'project' => $member->project_code, 'basic_pay' => (string) $member->basic_pay, 'currency' => $member->currency, 'active' => $member->active ? '1' : '0',
        ];
        $this->clearFeedback();
    }

    public function saveStaff(Payrolls $payrolls): void
    {
        $this->guard($this->staffEditing === 'new' ? ScreenAction::Create : ScreenAction::Edit);

        $this->attempt(function () use ($payrolls): void {
            $payrolls->saveStaff($this->staffEditing === 'new' ? null : StaffMember::query()->findOrFail((int) $this->staffEditing), $this->staff);
            $this->staffEditing = '';
            $this->notice = __('payroll.staff_saved');
        });
    }

    public function cancelStaff(): void
    {
        $this->staffEditing = '';
    }

    /** Reads HC HR now: new employees, changed contracts, and those who left (finance request of 2026-12-02). */
    public function syncHr(HrStaff $hr): void
    {
        $this->guard(ScreenAction::Edit);
        $this->clearFeedback();
        $result = $hr->sync();

        if ($result === null) {
            $this->problems = [__('payroll.hr.unavailable')];

            return;
        }

        $this->notice = __('payroll.hr.synced', $result);
    }

    /** Chooses one of the projects offered for an employee's place in HR (finance request of 2026-12-02). */
    public function chooseProject(int $id, string $project, Payrolls $payrolls): void
    {
        $this->guard(ScreenAction::Edit);
        $this->attempt(function () use ($id, $project, $payrolls): void {
            $member = $payrolls->chooseProject(StaffMember::query()->findOrFail($id), $project);
            $this->notice = __('payroll.links.chosen', ['name' => $member->name, 'project' => $project]);
        });
    }

    /** @var array<string, string> place of HR ("program|city|center") => the project linked to it */
    public array $placeLinks = [];

    public bool $showLinks = false;

    public function openLinks(HrProjects $projects): void
    {
        $this->guard(ScreenAction::Edit);
        $this->placeLinks = collect($projects->places())->mapWithKeys(fn (array $place): array => [$place['key'] => $place['linked']])->all();
        $this->showLinks = true;
        $this->clearFeedback();
    }

    public function closeLinks(): void
    {
        $this->showLinks = false;
    }

    /** Links a place of HR to the project chosen for it, and moves its employees there. */
    public function saveLink(string $key, HrProjects $projects): void
    {
        $this->guard(ScreenAction::Edit);
        abort_unless(preg_match('/^(\d+)\|(\d+)\|(\d*)$/', $key, $parts) === 1, 404);
        $project = (string) ($this->placeLinks[$key] ?? '');

        if ($project !== '' && ! GlProject::query()->whereKey($project)->exists()) {
            $this->problems = [__('payroll.problem.project')];

            return;
        }

        $moved = $projects->link((int) $parts[1], (int) $parts[2], $parts[3] === '' ? null : (int) $parts[3], $project, (int) $this->user()->getKey());
        $this->clearFeedback();
        $this->notice = $project === '' ? __('payroll.links.unlinked') : trans_choice('payroll.links.saved', $moved, ['count' => $moved, 'project' => $project]);
    }

    /** Opening the register reads HR first when it was not read in the last ten minutes. */
    public function updatedTab(string $tab): void
    {
        if ($tab === 'staff') {
            app(HrStaff::class)->syncIfStale();
        }
    }

    public function render(Payrolls $payrolls, CashVouchers $vouchers): View
    {
        $user = $this->user();
        abort_unless($user->canOnScreen('payroll', ScreenAction::View), 403);
        $current = ctype_digit($this->open) ? Payroll::query()->with(['lines', 'project'])->find((int) $this->open) : null;
        $arabic = app()->getLocale() === 'ar';
        // The salary split is a tab for those who may see it (finance clean-up of 2026-12-18).
        $tabs = $user->canOnScreen('salaries', ScreenAction::View) ? ['payrolls', 'staff', 'splits'] : ['payrolls', 'staff'];
        if (! in_array($this->tab, $tabs, true)) {
            $this->tab = 'payrolls';
        }

        return view('livewire.payroll', [
            'tabs' => $tabs,
            'payrolls' => Payroll::query()->with('project')->orderByDesc('month')->orderBy('project_code')->limit(120)->get(),
            'current' => $current,
            'totals' => $current !== null ? $payrolls->totals($current) : null,
            'projects' => GlProject::query()->inUse()
                ->when(($limit = auth()->user() instanceof User ? app(ProjectAccess::class)->limitedTo(auth()->user()) : null) !== null, fn ($query) => $query->whereIn('code', $limit ?? []))
                ->orderBy('code')->get()->mapWithKeys(fn (GlProject $project): array => [$project->code => $project->code.' · '.$project->name])->all(),
            'members' => $members = $this->tab === 'staff' ? $this->staffList() : collect(),
            'staffGroups' => $this->tab === 'staff' ? $this->staffGroups($members) : [],
            'staffTotal' => $this->tab === 'staff' ? StaffMember::query()->count() : 0,
            'staffPositions' => $this->tab === 'staff' ? StaffMember::query()->whereNotNull('position')->where('position', '!=', '')->distinct()->orderBy('position')->pluck('position')->all() : [],
            'hr' => $this->tab === 'staff' ? [
                'linked' => ($hr = app(HrStaff::class))->isAvailable(),
                'salaries' => $hr->readsSalaries(),
                // Why the link does not work, for those who manage the register to pass on to IT (2026-12-02).
                'problem' => $user->canOnScreen('payroll', ScreenAction::Edit) ? $hr->problem() : null,
                'last' => $hr->lastSync()?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                // Where the employees come from, and whether projects can be found at all (2026-12-04).
                'source' => DataLinks::usesHub() ? 'HC Hub' : 'HC HR',
                'agreementsLinked' => Schema::hasColumn('gl_contracts', 'tracking_agreement_id') ? Contract::query()->whereNotNull('tracking_agreement_id')->count() : 0,
            ] : null,
            'editingFromHr' => $this->staffEditing !== '' && $this->staffEditing !== 'new' && (StaffMember::query()->find((int) $this->staffEditing)?->fromHr() ?? false),
            // The links of HR's places to projects (2026-12-02), with the names of HR's programs, cities and centers.
            'places' => $this->tab === 'staff' && $this->showLinks ? app(HrProjects::class)->places() : [],
            'placeNames' => $this->tab === 'staff' && $this->showLinks ? app(HrStaff::class)->placeNames() : ['programs' => [], 'cities' => [], 'centers' => []],
            'canCreate' => $user->canOnScreen('payroll', ScreenAction::Create),
            'canEdit' => $user->canOnScreen('payroll', ScreenAction::Edit),
            'canDelete' => $user->canOnScreen('payroll', ScreenAction::Delete),
            ...$this->signingState(SignedPapers::PAYROLL, $current !== null ? (string) $current->id : null),
            'mayApprove' => $current !== null && $user->canOnScreen('payroll', ScreenAction::Approve) && $payrolls->mayApprove($user, $current),
            'cashAccounts' => $current !== null && $current->status === Payroll::APPROVED
                ? $vouchers->cashAccounts()->filter(fn ($account): bool => $account->currency === $current->pay_currency)->map(fn ($account): string => $account->code.' · '.($arabic ? $account->name_ar : $account->name_en))->all()
                : [],
        ]);
    }

    /**
     * The staff register as searched, filtered and ordered on the screen.
     *
     * @return Collection<int, StaffMember>
     */
    private function staffList(): Collection
    {
        $term = trim($this->staffSearch);
        $sort = in_array($this->staffSort, self::STAFF_SORTS, true) ? $this->staffSort : 'name';
        $column = $sort === 'project' ? 'project_code' : $sort;
        $direction = $this->staffDir === 'desc' ? 'desc' : 'asc';

        return StaffMember::query()
            ->when($term !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('position', 'like', '%'.$term.'%')
                ->orWhere('project_code', 'like', '%'.$term.'%')
                ->orWhere('employee_id', 'like', $term.'%')))
            ->when($this->staffProject === '-', fn ($query) => $query->where('project_code', ''))
            ->when($this->staffProject !== '' && $this->staffProject !== '-', fn ($query) => $query->where('project_code', $this->staffProject))
            ->when($this->staffState !== '', fn ($query) => $query->where('active', $this->staffState === 'active'))
            ->when($this->staffSource === 'hr', fn ($query) => $query->whereNotNull('hr_employee_id'))
            ->when($this->staffSource === 'here', fn ($query) => $query->whereNull('hr_employee_id'))
            ->when($this->staffCurrency !== '', fn ($query) => $query->where('currency', $this->staffCurrency))
            ->orderBy($column, $direction)
            ->orderBy('name')
            ->get();
    }

    /**
     * The list in groups, each with its count and its pay per currency; one group without a heading when not grouped.
     *
     * @param  Collection<int, StaffMember>  $members
     * @return list<array{key: string, label: string, members: Collection<int, StaffMember>, pay: array<string, string>}>
     */
    private function staffGroups(Collection $members): array
    {
        $group = in_array($this->staffGroup, self::STAFF_GROUPS, true) ? $this->staffGroup : '';
        $label = fn (StaffMember $member): string => match ($group) {
            'project' => $member->project_code === '' ? __('payroll.hr.choose_project') : $member->project_code,
            'position' => (string) ($member->position ?: __('payroll.staff_tools.no_position')),
            'currency' => $member->currency,
            'state' => $member->active ? __('payroll.staff_tools.active') : __('payroll.staff_tools.inactive'),
            'source' => $member->fromHr() ? __('payroll.staff_tools.from_hr') : __('payroll.staff_tools.from_here'),
            default => '',
        };

        $groups = $members->groupBy($label);
        if ($group !== '') {
            $groups = $groups->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $groups->map(fn (Collection $theirs, string $key): array => [
            'key' => md5($key),
            'label' => $key,
            'members' => $theirs->values(),
            'pay' => $theirs->where('active', true)->groupBy('currency')
                ->map(fn (Collection $same): string => array_reduce($same->pluck('basic_pay')->all(), fn (string $sum, mixed $pay): string => bcadd($sum, (string) $pay, 2), '0.00'))
                ->sortKeys()->all(),
        ])->values()->all();
    }

    private function load(Payroll $payroll): void
    {
        $this->open = (string) $payroll->id;
        $this->rate = $payroll->rate !== null ? rtrim(rtrim((string) $payroll->rate, '0'), '.') : '';
        $this->returnReason = '';
        $this->edits = $payroll->lines()->get()->mapWithKeys(fn (PayrollLine $line): array => [$line->id => [
            'adjustment' => $this->plain($line->adjustment), 'unpaid_days' => $this->plain($line->unpaid_days),
            'other_deductions' => $this->plain($line->other_deductions), 'notes' => (string) $line->notes,
        ]])->all();
    }

    /** "0" for zero, "12.5" for 12.50: easier to type over. */
    private function plain(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /** Runs an action, showing the rules' refusals instead of failing. */
    private function attempt(callable $action): void
    {
        $this->clearFeedback();

        try {
            $action();
        } catch (PayrollException $refused) {
            $this->problems = $refused->problems;
        } catch (LedgerRuleException $refused) {
            $this->problems = array_map(fn ($violation): string => $violation->message, $refused->violations);
        }
    }

    private function current(): Payroll
    {
        return Payroll::query()->findOrFail((int) $this->open);
    }

    private function clearFeedback(): void
    {
        $this->notice = null;
        $this->problems = [];
    }

    private function guard(ScreenAction $action): void
    {
        abort_unless($this->user()->canOnScreen('payroll', $action), 403);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
