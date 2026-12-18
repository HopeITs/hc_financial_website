<?php

namespace App\Livewire;

use App\Enums\ScreenAction;
use App\Livewire\Concerns\HasFormDraft;
use App\Models\GlBudgetLine;
use App\Models\PayrollSplit;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollSplits;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The salary split: the percentages that split each employee's salary over projects and budget lines, which the
 * monthly payroll pays by (Payrolls). It is the payroll's "Salary split" tab (finance clean-up of 2026-12-18); its own
 * address leads there.
 *
 * The salary allocation voucher typed here by hand and the invoice shared between projects went with that clean-up:
 * the payroll pays the salaries, and a payment voucher takes lines on several projects.
 */
#[Layout('components.layouts.app')]
class Salaries extends Component
{
    use HasFormDraft;

    private const BLANK_SPLIT = ['budget_line' => '', 'percent' => ''];

    /** Shown inside the payroll page, without its own title. */
    public bool $embedded = false;

    public string $employeeId = '';

    public string $employeeName = '';

    public string $changeDate = '';

    /** @var array<int, array<string, string>> */
    public array $splitRows = [];

    public ?string $notice = null;

    /** @var list<string> */
    public array $failures = [];

    public function mount(bool $embedded = false): void
    {
        $this->embedded = $embedded;
        $this->changeDate = now()->toDateString();
        $this->splitRows = [self::BLANK_SPLIT];
    }

    /** Choosing someone from the staff register brings their name and the split in force. */
    public function updatedEmployeeId(PayrollSplits $splits): void
    {
        $this->resetFeedback();
        $member = Schema::hasTable('gl_staff') ? StaffMember::query()->where('employee_id', (int) $this->employeeId)->first() : null;
        $this->employeeName = $member !== null ? (string) $member->name : '';

        if ($this->employeeId !== '') {
            $this->loadSplit($splits);
        }
    }

    /** Fills the split editor with the split that is in force for the month of the change date. */
    public function loadSplit(PayrollSplits $splits): void
    {
        $this->resetFeedback();
        $this->guard(ScreenAction::View);

        $day = $this->day($this->changeDate) ?? CarbonImmutable::today();
        $current = $splits->forMonth((int) $this->employeeId, $day);

        if ($current->isEmpty()) {
            $this->splitRows = [self::BLANK_SPLIT];
            $this->notice = __('salaries.splits.none');

            return;
        }

        $this->employeeName = $current->first()->employee_name ?? $this->employeeName;
        $this->splitRows = $current->map(fn (PayrollSplit $row) => ['budget_line' => $row->budget_line_key, 'percent' => (string) $row->percent])->values()->all();
    }

    public function addSplitRow(): void
    {
        $this->splitRows[] = self::BLANK_SPLIT;
    }

    public function removeSplitRow(int $index): void
    {
        unset($this->splitRows[$index]);
        $this->splitRows = $this->splitRows === [] ? [self::BLANK_SPLIT] : array_values($this->splitRows);
    }

    public function saveSplit(PayrollSplits $splits): void
    {
        $this->resetFeedback();
        $this->guard(ScreenAction::Create);

        $changedOn = $this->day($this->changeDate);

        if ($changedOn === null) {
            $this->failures = [__('salaries.problem.date')];

            return;
        }

        try {
            $from = $splits->replace((int) $this->employeeId, $this->employeeName, $changedOn, array_values($this->splitRows));
        } catch (PayrollException $e) {
            $this->failures = $e->problems;

            return;
        }

        $this->forgetDraft();
        $this->notice = __('salaries.splits.saved', ['date' => $from->toDateString()]);
    }

    protected function draftFields(): array
    {
        return ['employeeId', 'employeeName', 'changeDate', 'splitRows'];
    }

    protected function draftScreen(): string
    {
        return 'salaries';
    }

    protected function draftPermission(): array
    {
        return ['salaries', 'create'];
    }

    /**
     * Split rows come back with exactly their own fields, as text; an empty list gets one blank row.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function restoredDraft(array $payload): void
    {
        $rows = [];

        foreach (is_array($payload['splitRows'] ?? null) ? $payload['splitRows'] : [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $clean = self::BLANK_SPLIT;
            foreach (array_keys(self::BLANK_SPLIT) as $field) {
                if (isset($row[$field]) && is_scalar($row[$field])) {
                    $clean[$field] = (string) $row[$field];
                }
            }
            $rows[] = $clean;
        }

        $this->splitRows = $rows !== [] ? $rows : [self::BLANK_SPLIT];
    }

    public function render(): View
    {
        $this->guard(ScreenAction::View);

        return view('livewire.salaries', [
            'budgetLines' => GlBudgetLine::query()->orderBy('project_code')->orderBy('key')->get(['key', 'project_code', 'name', 'account_code']),
            'staff' => Schema::hasTable('gl_staff') ? StaffMember::query()->whereNotNull('employee_id')->orderBy('name')->get(['employee_id', 'name', 'project_code']) : collect(),
            'canCreate' => auth()->user() instanceof User && auth()->user()->canOnScreen('salaries', ScreenAction::Create),
        ]);
    }

    private function guard(ScreenAction $action): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->canOnScreen('salaries', $action), 403);

        return $user;
    }

    private function day(string $text): ?CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $text);

        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $text ? $day : null;
    }

    private function resetFeedback(): void
    {
        $this->notice = null;
        $this->failures = [];
    }
}
