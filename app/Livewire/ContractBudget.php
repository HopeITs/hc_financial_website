<?php

namespace App\Livewire;

use App\Enums\AccountClass;
use App\Enums\AccountLevel;
use App\Models\Contract;
use App\Models\ContractAudit;
use App\Models\ContractProject;
use App\Models\GlAccount;
use App\Models\GlBudgetLine;
use App\Models\User;
use App\Services\Contracts\BudgetAccountSuggester;
use App\Services\Contracts\BudgetSheetReader;
use App\Services\Contracts\ContractActuals;
use App\Services\Contracts\ContractAuditTrail;
use App\Services\Contracts\ContractBudgets;
use App\Services\Contracts\ContractException;
use App\Services\Excel\ExcelSheet;
use App\Services\Projects\ProjectAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The budget of each project of one agreement, shown in the agreement's Projects tab: the budget lines of the project,
 * each on one expense account, in the agreement currency, with their total against the project's share. Lines are
 * added and removed while the agreement is open, also after approval: an agreement approved before its budget matched
 * its shares is matched here later. A whole budget can come from Excel: the file is read, an account is proposed for
 * each line (BudgetAccountSuggester), and the person checks the preview before every ticked line is added at once.
 */
class ContractBudget extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $contractId;

    public string $lineProject = '';

    public string $lineName = '';

    public string $lineAccount = '';

    public string $lineAmount = '';

    /** The donor's budget category of the new line (2026-11-26). */
    public string $lineCategory = '';

    public string $importProject = '';

    public ?TemporaryUploadedFile $budgetFile = null;

    /** @var list<array{include: bool, category: string, name: string, account: string, source: string, amount: string, note: string}> the read file, being checked */
    public array $importRows = [];

    /** @var list<string> the currencies of the amount column the file was read from */
    public array $importCurrencies = [];

    public ?string $notice = null;

    /** @var list<string> */
    public array $problems = [];

    /** The key of the budget line being changed, or '' (finance request of 2026-11-30). */
    public string $editKey = '';

    /** @var array{project: string, name: string, account: string, amount: string, category: string} */
    public array $edit = ['project' => '', 'name' => '', 'account' => '', 'amount' => '', 'category' => ''];

    /**
     * The budget on view (finance feedback of 2026-12-02): one project's code, or 'all' for every project together.
     * Empty picks the one project of a one-project agreement, else all of them.
     */
    #[Url(as: 'budget', except: '')]
    public string $view = '';

    /** How the lines are folded into groups: by the donor's budget category, or by expense account. */
    public string $groupBy = 'category';

    public function mount(int $contractId, ProjectAccess $access): void
    {
        Gate::authorize('screen', ['contracts', 'view']);
        abort_unless(Contract::query()->whereKey($contractId)->visibleTo($access->limitedTo($this->user()))->exists(), 404);

        $this->contractId = $contractId;
    }

    /** Opens a project's tab (or 'all'): a new line and an Excel budget then go to that project. */
    public function showProject(string $code): void
    {
        $this->view = $code;
        $this->editKey = '';
        $this->resetValidation();

        if ($code !== 'all') {
            $this->lineProject = $code;
            if ($this->importRows === []) {
                $this->importProject = $code;
            }
        }
    }

    public function updatedView(string $code): void
    {
        $this->showProject($code);
    }

    public function updatedGroupBy(string $groupBy): void
    {
        $this->groupBy = in_array($groupBy, ['category', 'account'], true) ? $groupBy : 'category';
    }

    public function addLine(ContractBudgets $budgets): void
    {
        $contract = $this->changeableContract();
        $this->lineName = trim($this->lineName);

        $data = $this->validate([
            'lineProject' => ['required', Rule::in($contract->projects()->pluck('project_code')->all())],
            'lineName' => ['required', 'string', 'max:200', 'not_regex:/\|/'],
            'lineAccount' => ['required', Rule::in(array_keys($this->accounts()))],
            'lineAmount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
        ]);

        if (GlBudgetLine::query()->whereKey(ContractBudgets::key($data['lineProject'], $data['lineName']))->exists()) {
            $this->addError('lineName', __('contracts.budget_line_exists'));

            return;
        }

        $budgets->add($contract, $data['lineProject'], $data['lineName'], $data['lineAccount'], $data['lineAmount'], $this->user(), 'form', $this->lineCategory);

        $this->reset('lineName', 'lineAccount', 'lineAmount', 'lineCategory');
        $this->say(__('contracts.budget_line_added'));
        $this->dispatch('budget-changed');
    }

    /**
     * Reads an Excel budget for one project and proposes an account for each line. Nothing is saved yet: the person
     * checks the preview, changes what is wrong, and then adds the whole budget with importBudget().
     */
    public function readBudgetFile(BudgetSheetReader $reader, BudgetAccountSuggester $suggester): void
    {
        $contract = $this->changeableContract();

        $data = $this->validate([
            'importProject' => ['required', Rule::in($contract->projects()->pluck('project_code')->all())],
            'budgetFile' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        try {
            $read = $reader->read($this->budgetFile->getRealPath(), $contract->currency);
        } catch (InvalidArgumentException $unreadable) {
            $this->addError('budgetFile', $unreadable->getMessage());

            return;
        } catch (Throwable) {
            $this->addError('budgetFile', __('contracts.import_unreadable'));

            return;
        }

        if ($read === []) {
            $this->addError('budgetFile', __('contracts.import_empty'));

            return;
        }

        $accounts = $this->accounts();
        $otherNames = $this->accounts(otherLanguage: true);
        $existing = GlBudgetLine::query()->where('project_code', $data['importProject'])->pluck('name')->map(fn ($name): string => mb_strtolower((string) $name))->all();
        $seen = [];
        $rows = [];

        foreach ($read as $line) {
            $name = mb_substr(trim(str_replace('|', '/', $line['name'])), 0, 200);
            $suggestion = $suggester->suggest($line['type'] ?: $line['category'], $name, $accounts, $otherNames);
            $taken = in_array(mb_strtolower($name), $existing, true) || in_array(mb_strtolower($name), $seen, true);
            $seen[] = mb_strtolower($name);

            $rows[] = [
                'include' => ! $taken,
                'category' => $line['category'],
                'name' => $name,
                'account' => (string) ($suggestion['account'] ?? ''),
                'source' => (string) ($suggestion['source'] ?? ''),
                'amount' => $line['budget'],
                'note' => $taken ? 'duplicate' : '',
            ];
        }

        $this->importRows = $rows;
        $this->importCurrencies = array_values(array_unique(array_column($read, 'currency')));
        $this->budgetFile = null;
        $this->problems = [];
        $this->notice = null;
    }

    /** Saves the checked preview: every ticked line, all at once. */
    public function importBudget(ContractBudgets $budgets): void
    {
        $contract = $this->changeableContract();
        abort_if($this->importRows === [], 422);

        $rules = ['importProject' => ['required', Rule::in($contract->projects()->pluck('project_code')->all())]];
        $accounts = array_map('strval', array_keys($this->accounts()));

        foreach ($this->importRows as $index => $row) {
            $this->importRows[$index]['name'] = trim((string) $row['name']);

            if (! ($row['include'] ?? false)) {
                continue;
            }

            $rules["importRows.$index.name"] = ['required', 'string', 'max:200', 'not_regex:/\|/'];
            $rules["importRows.$index.account"] = ['required', Rule::in($accounts)];
            $rules["importRows.$index.amount"] = ['required', 'numeric', 'gt:0', 'max:9999999999999'];
        }

        $data = $this->validate($rules, [], [
            'importRows.*.name' => __('contracts.budget_line'),
            'importRows.*.account' => __('contracts.budget_account'),
            'importRows.*.amount' => __('contracts.budget_amount'),
        ]);

        $chosen = array_values(array_filter($this->importRows, fn (array $row): bool => (bool) ($row['include'] ?? false)));
        if ($chosen === []) {
            $this->problems = [__('contracts.import_nothing_chosen')];

            return;
        }

        $names = array_map(fn (array $row): string => mb_strtolower($row['name']), $chosen);
        $keys = array_map(fn (array $row): string => ContractBudgets::key($data['importProject'], $row['name']), $chosen);
        $clashes = array_unique(array_merge(
            array_keys(array_filter(array_count_values($names), fn (int $count): bool => $count > 1)),
            GlBudgetLine::query()->whereIn('key', $keys)->pluck('name')->map(fn ($name): string => mb_strtolower((string) $name))->all(),
        ));

        if ($clashes !== []) {
            $this->problems = [__('contracts.import_duplicates', ['names' => implode('، ', $clashes)])];
            $this->notice = null;

            return;
        }

        $count = $budgets->addMany($contract, $data['importProject'], array_map(fn (array $row): array => [
            'name' => $row['name'], 'account' => (string) $row['account'], 'amount' => (string) $row['amount'], 'category' => (string) ($row['category'] ?? ''),
        ], $chosen), $this->user());

        $this->cancelImport();
        $this->say(trans_choice('contracts.import_done', $count, ['count' => $count]));
        $this->dispatch('budget-changed');
    }

    /** Sets a line's budget category: it only groups lines in the donor's report, so a used line takes it too. */
    public function setCategory(string $key, string $category, ContractBudgets $budgets): void
    {
        $contract = $this->changeableContract();
        $line = GlBudgetLine::query()->whereKey($key)->whereIn('project_code', $contract->projects()->pluck('project_code'))->firstOrFail();
        $budgets->setCategory($line, $category);
        $this->say(__('contracts.budget_category_saved'));
    }

    /** Opens a line to change it: its amount and category always; its name, account and project while it is unused. */
    public function editLine(string $key): void
    {
        $contract = $this->changeableContract();
        $line = GlBudgetLine::query()->whereKey($key)->whereIn('project_code', $contract->projects()->pluck('project_code'))->firstOrFail();
        $this->resetValidation();
        $this->editKey = $line->key;
        $this->edit = [
            'project' => $line->project_code, 'name' => $line->name, 'account' => $line->account_code,
            'amount' => (string) $line->budget, 'category' => (string) ($line->category ?? ''),
        ];
    }

    public function cancelEdit(): void
    {
        $this->editKey = '';
        $this->resetValidation();
    }

    public function saveLine(ContractBudgets $budgets): void
    {
        $contract = $this->changeableContract();
        $line = GlBudgetLine::query()->whereKey($this->editKey)->whereIn('project_code', $contract->projects()->pluck('project_code'))->firstOrFail();
        $this->edit['name'] = trim($this->edit['name']);

        $data = $this->validate([
            'edit.project' => ['required', Rule::in($contract->projects()->pluck('project_code')->all())],
            'edit.name' => ['required', 'string', 'max:200', 'not_regex:/\|/'],
            'edit.account' => ['required', Rule::in(array_map('strval', array_keys($this->accounts())))],
            'edit.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'edit.category' => ['nullable', 'string', 'max:200'],
        ], [], [
            'edit.project' => __('contracts.project'), 'edit.name' => __('contracts.budget_line'),
            'edit.account' => __('contracts.budget_account'), 'edit.amount' => __('contracts.budget_amount'),
        ])['edit'];

        try {
            $budgets->change($contract, $line, [
                'project' => $data['project'], 'name' => $data['name'], 'account' => (string) $data['account'],
                'amount' => (string) $data['amount'], 'category' => (string) ($data['category'] ?? ''),
            ], $this->user());
        } catch (ContractException $refused) {
            $this->problems = $refused->problems;
            $this->notice = null;

            return;
        }

        $this->editKey = '';
        $this->say(__('contracts.budget_line_changed'));
        $this->dispatch('budget-changed');
    }

    /**
     * An empty budget in the layout the import reads (finance request of 2026-11-30): category, line, type, units,
     * unit cost and total in the agreement's currency, with two example lines.
     */
    public function budgetTemplate(ExcelSheet $sheet): StreamedResponse
    {
        Gate::authorize('screen', ['contracts', 'view']);
        $currency = $this->contract()->currency;

        $path = $sheet->write([
            'Budget' => [
                'headings' => ['Category (التصنيف)', 'Budget line (البند)', 'Type (النوع)', 'Units (العدد)', 'Unit cost (سعر الوحدة)', 'Total '.$currency.' (الإجمالي)'],
                'rows' => [
                    ['Staff', 'Project coordinator', 'Salaries', 12, 800, 9600],
                    ['Activities', 'Training workshops', 'Training', 4, 1500, 6000],
                ],
            ],
        ], app()->getLocale() === 'ar');

        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, 'budget-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function cancelImport(): void
    {
        $this->reset('importRows', 'importCurrencies', 'budgetFile');
        $this->resetValidation();
    }

    public function removeLine(string $key, ContractBudgets $budgets): void
    {
        $contract = $this->changeableContract();
        $line = GlBudgetLine::query()->whereKey($key)->whereIn('project_code', $contract->projects()->pluck('project_code'))->firstOrFail();

        if ($budgets->isUsed($line)) {
            $this->problems = [__('contracts.budget_line_used')];
            $this->notice = null;

            return;
        }

        $budgets->remove($contract, $line, $this->user());
        $this->say(__('contracts.budget_line_removed'));
        $this->dispatch('budget-changed');
    }

    public function render(ContractActuals $actuals, ContractAuditTrail $trail): View
    {
        $contract = $this->contract()->load('projects.project');
        $codes = $contract->projects->pluck('project_code')->all();
        // Without budget categories in the database, the lines fold by expense account.
        if (! app(ContractBudgets::class)->hasCategories()) {
            $this->groupBy = 'account';
        }
        $lines = GlBudgetLine::query()->with('account')->whereIn('project_code', $codes)->orderBy('project_code')->orderBy('name')->get()->groupBy('project_code');
        $spent = $actuals->spentByLine($contract, $lines->flatten()->pluck('key')->all());
        $received = $actuals->receivedByProject($contract);
        $sum = fn (array $amounts): string => array_reduce($amounts, fn (string $total, mixed $amount): string => bcadd($total, (string) $amount, 2), '0.00');

        $sections = $contract->projects->map(function (ContractProject $share) use ($lines, $spent, $received, $sum): array {
            $projectLines = $lines->get($share->project_code, collect());
            $total = $sum($projectLines->pluck('budget')->all());
            $projectSpent = $sum($projectLines->map(fn (GlBudgetLine $line): string => $spent[$line->key] ?? '0.00')->all());

            return [
                'share' => $share,
                'lines' => $projectLines,
                'total' => $total,
                'balanced' => bccomp($total, (string) $share->amount, 2) === 0,
                'spent' => $projectSpent,
                'remaining' => bcsub($total, $projectSpent, 2),
                'used' => $this->percent($projectSpent, $total),
                'received' => $received[$share->project_code] ?? '0.00',
                'groups' => $this->groups($projectLines, $spent),
            ];
        });

        $current = in_array($this->view, $codes, true) ? $this->view : (count($codes) === 1 && $this->view !== 'all' ? $codes[0] : 'all');
        if ($current !== 'all' && $this->lineProject === '') {
            $this->lineProject = $current;
        }
        if ($current !== 'all' && $this->importProject === '') {
            $this->importProject = $current;
        }

        $overall = [
            'share' => $sum($contract->projects->pluck('amount')->all()),
            'total' => $sum($sections->pluck('total')->all()),
            'spent' => $sum($sections->pluck('spent')->all()),
            'received' => $sum($sections->pluck('received')->all()),
        ];
        $overall['remaining'] = bcsub($overall['total'], $overall['spent'], 2);
        $overall['used'] = $this->percent($overall['spent'], $overall['total']);

        $chosen = array_filter($this->importRows, fn (array $row): bool => (bool) ($row['include'] ?? false));
        $importTotal = $sum(array_map(fn (array $row): string => is_numeric($row['amount'] ?? null) ? (string) $row['amount'] : '0', $chosen));
        $importShare = (string) ($contract->projects->firstWhere('project_code', $this->importProject)?->amount ?? '0');
        $history = $trail->latest($contract, limit: 1, actions: ContractAudit::BUDGET_ACTIONS);

        return view('livewire.contract-budget', [
            'used' => $lines->flatten()->mapWithKeys(fn (GlBudgetLine $line): array => [$line->key => $line->key === $this->editKey && app(ContractBudgets::class)->isUsed($line)])->all(),
            'contract' => $contract,
            'sections' => $sections,
            'current' => $current,
            'overall' => $overall,
            'allGroups' => $this->groups($lines->flatten(), $spent),
            'projectNames' => $sections->mapWithKeys(fn (array $section): array => [$section['share']->project_code => (string) $section['share']->project?->name])->all(),
            'importTotal' => $importTotal,
            'importShare' => $importShare,
            'importMatches' => bccomp($importTotal, $importShare, 2) === 0,
            'importOtherCurrency' => array_values(array_diff($this->importCurrencies, [$contract->currency])),
            'importUnassigned' => count(array_filter($chosen, fn (array $row): bool => ($row['account'] ?? '') === '')),
            'spent' => $spent,
            'accounts' => $this->accounts(),
            'canChange' => Gate::allows('screen', ['contracts', 'edit']) && $contract->isOpen(),
            'hasCategories' => app(ContractBudgets::class)->hasCategories(),
            'needsMatching' => $contract->isApproved() && $sections->contains(fn (array $section): bool => ! $section['balanced']),
            // The changes have their own tab now (finance request of 2026-11-30); here only the latest one shows.
            'lastChange' => $history->first(),
            'changeCount' => ContractAudit::query()->where('contract_id', $contract->id)->whereIn('action', ContractAudit::BUDGET_ACTIONS)->count(),
        ]);
    }

    /** @return array<string, string> the active expense posting accounts, code => "code · name" (in the other language on request) */
    private function accounts(bool $otherLanguage = false): array
    {
        $arabic = (app()->getLocale() === 'ar') !== $otherLanguage;

        return GlAccount::query()
            ->where('class', AccountClass::Expenses->value)->where('level', AccountLevel::Posting->value)->where('is_active', true)
            ->orderBy('code')->get(['code', 'name_en', 'name_ar'])
            ->mapWithKeys(fn (GlAccount $account): array => [$account->code => $account->code.' · '.($arabic ? $account->name_ar : $account->name_en)])
            ->all();
    }

    /**
     * Folds budget lines into groups, like the chart of accounts: by the donor's category (lines without one last) or by
     * expense account, each with its budget, spent and remaining, and each line with its own.
     *
     * @param  Collection<int, GlBudgetLine>  $lines
     * @param  array<string, string>  $spent  line key => spent
     * @return list<array{key: string, label: string, code: string, budget: string, spent: string, remaining: string, used: int, over: bool, lines: list<array{line: GlBudgetLine, spent: string, remaining: string, used: int, over: bool, search: string}>}>
     */
    private function groups(Collection $lines, array $spent): array
    {
        $arabic = app()->getLocale() === 'ar';
        $byAccount = $this->groupBy === 'account';
        $groups = [];

        foreach ($lines as $line) {
            $accountName = (string) ($arabic ? $line->account?->name_ar : $line->account?->name_en);
            $category = trim((string) $line->category);
            $key = $byAccount ? (string) $line->account_code : ($category === '' ? "\u{FFFF}" : mb_strtolower($category));

            $groups[$key] ??= [
                'key' => md5($key),
                'label' => $byAccount ? $accountName : ($category === '' ? __('contracts.budget_no_category') : $category),
                'code' => $byAccount ? (string) $line->account_code : '',
                'budget' => '0.00', 'spent' => '0.00', 'lines' => [],
            ];

            $lineSpent = (string) ($spent[$line->key] ?? '0.00');
            $groups[$key]['budget'] = bcadd($groups[$key]['budget'], (string) $line->budget, 2);
            $groups[$key]['spent'] = bcadd($groups[$key]['spent'], $lineSpent, 2);
            $groups[$key]['lines'][] = [
                'line' => $line,
                'spent' => $lineSpent,
                'remaining' => bcsub((string) $line->budget, $lineSpent, 2),
                'used' => $this->percent($lineSpent, (string) $line->budget),
                'over' => bccomp($lineSpent, (string) $line->budget, 2) > 0,
                'search' => mb_strtolower(implode(' ', [$line->name, $line->account_code, $accountName, $category, $line->project_code])),
            ];
        }

        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values(array_map(fn (array $group): array => $group + [
            'remaining' => bcsub($group['budget'], $group['spent'], 2),
            'used' => $this->percent($group['spent'], $group['budget']),
            'over' => bccomp($group['spent'], $group['budget'], 2) > 0,
        ], $groups));
    }

    /** How much of a budget is spent, as a whole percentage from 0 to 100 (for the bars). */
    private function percent(string $spent, string $budget): int
    {
        if (bccomp($budget, '0', 2) <= 0) {
            return bccomp($spent, '0', 2) > 0 ? 100 : 0;
        }

        return (int) max(0, min(100, round((float) bcdiv(bcmul($spent, '100', 4), $budget, 4))));
    }

    /** The agreement, while its budget may change: by the preparing roles, until the agreement is ended or cancelled. */
    private function changeableContract(): Contract
    {
        Gate::authorize('screen', ['contracts', 'edit']);
        $contract = $this->contract();
        abort_unless($contract->isOpen(), 403);

        return $contract;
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

    private function say(string $message): void
    {
        $this->problems = [];
        $this->notice = $message;
    }
}
