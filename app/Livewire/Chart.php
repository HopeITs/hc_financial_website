<?php

namespace App\Livewire;

use App\Enums\AccountClass;
use App\Enums\AccountLevel;
use App\Enums\NormalSide;
use App\Livewire\Concerns\HasFormDraft;
use App\Models\GlAccount;
use App\Models\GlCity;
use App\Models\GlProject;
use App\Services\Chart\AccountBalances;
use App\Services\Ledger\AccountMovements;
use App\Services\Ledger\Currencies;
use App\Services\Ledger\NetAssets;
use App\Services\Treasury\DailyValuation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The chart of accounts: the five classes, or one account with its path, rules and the accounts below it,
 * with filters, balances and an editor. The tree to pick an account lives in the main sidebar.
 * A used account (a voucher line points at it) can only be deactivated and keeps its code, class and currency.
 */
#[Layout('components.layouts.app')]
class Chart extends Component
{
    use HasFormDraft;

    #[Url(as: 'account')]
    public ?string $code = null;

    public string $classFilter = '';

    public bool $postingOnly = false;

    public string $search = '';

    public bool $showEditor = false;

    /** The code being edited, or null while adding. */
    public ?string $editing = null;

    public string $formCode = '';

    public string $formLevel = 'posting';

    public string $formNameEn = '';

    public string $formNameAr = '';

    public string $formParent = '';

    public string $formClass = 'assets';

    public string $formSide = 'debit';

    public string $formCurrency = 'USD';

    public string $formCity = '';

    public bool $formCash = false;

    public string $formStatementLine = '';

    /** @var list<string> */
    public array $formTags = [];

    public string $formNote = '';

    public bool $showDeleteConfirm = false;

    public ?string $confirmDelete = null;

    public ?string $notice = null;

    /** The movements report of an open account: a period, or every movement. */
    #[Url(as: 'from')]
    public string $movFrom = '';

    #[Url(as: 'to')]
    public string $movTo = '';

    #[Url(as: 'all')]
    public bool $movAll = false;

    public bool $showCities = false;

    public ?int $editingCity = null;

    public string $cityName = '';

    public string $cityNameAr = '';

    public function mount(): void
    {
        if ($this->movFrom === '' && $this->movTo === '' && ! $this->movAll) {
            $this->movFrom = now()->startOfMonth()->toDateString();
            $this->movTo = now()->toDateString();
        }
    }

    public function openCities(): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $this->resetValidation();
        $this->reset('editingCity', 'cityName', 'cityNameAr');
        $this->showCities = true;
    }

    public function closeCities(): void
    {
        $this->showCities = false;
    }

    public function editCity(int $id): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $city = GlCity::query()->findOrFail($id);
        $this->resetValidation();
        $this->editingCity = $city->id;
        $this->cityName = $city->name;
        $this->cityNameAr = (string) $city->name_ar;
    }

    public function cancelCityEdit(): void
    {
        $this->reset('editingCity', 'cityName', 'cityNameAr');
        $this->resetValidation();
    }

    /** Adds a city, or renames the one being edited; a rename follows the accounts and projects linked to it. */
    public function saveCity(): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $this->cityName = trim($this->cityName);
        $data = $this->validate([
            'cityName' => ['required', 'string', 'max:255', Rule::unique('gl_cities', 'name')->ignore($this->editingCity)],
            'cityNameAr' => ['nullable', 'string', 'max:255'],
        ]);
        $nameAr = trim((string) $data['cityNameAr']) ?: null;

        if ($this->editingCity === null) {
            GlCity::query()->create(['name' => $data['cityName'], 'name_ar' => $nameAr]);
            $this->notice = __('chart.city_added');
        } else {
            $city = GlCity::query()->findOrFail($this->editingCity);
            DB::transaction(function () use ($city, $data, $nameAr): void {
                if ($city->name !== $data['cityName']) {
                    GlAccount::query()->where('city', $city->name)->update(['city' => $data['cityName']]);
                    GlProject::query()->where('city', $city->name)->update(['city' => $data['cityName']]);
                }
                $city->update(['name' => $data['cityName'], 'name_ar' => $nameAr]);
            });
            $this->notice = __('chart.city_saved');
        }

        $this->reset('editingCity', 'cityName', 'cityNameAr');
    }

    public function toggleCity(int $id): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $city = GlCity::query()->findOrFail($id);
        $city->update(['is_active' => ! $city->is_active]);
    }

    public function openAdd(?string $parent = null): void
    {
        Gate::authorize('screen', ['chart', 'create']);

        $this->resetValidation();
        $this->reset('formCode', 'formNameEn', 'formNameAr', 'formCity', 'formCash', 'formStatementLine', 'formTags', 'formNote', 'formParent');
        $this->editing = null;
        $this->formLevel = 'posting';
        $this->formClass = 'assets';
        $this->formSide = 'debit';
        $this->formCurrency = 'USD';

        $parentAccount = $parent !== null ? GlAccount::query()->where('code', $parent)->where('level', 'header')->first() : null;
        if ($parentAccount !== null) {
            $this->formParent = $parentAccount->code;
            $this->formClass = $parentAccount->class->value;
            $this->formSide = $parentAccount->normal_side->value;
        }

        $this->showEditor = true;
    }

    public function openEdit(string $code): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $account = GlAccount::query()->findOrFail($code);

        $this->resetValidation();
        $this->editing = $account->code;
        $this->formCode = $account->code;
        $this->formLevel = $account->level->value;
        $this->formNameEn = $account->name_en;
        $this->formNameAr = $account->name_ar;
        $this->formParent = (string) $account->parent_code;
        $this->formClass = $account->class->value;
        $this->formSide = $account->normal_side->value;
        $this->formCurrency = (string) ($account->currency ?? 'USD');
        $this->formCity = (string) $account->city;
        $this->formCash = $account->is_cash;
        $this->formStatementLine = (string) $account->statement_line;
        $this->formTags = $account->required_tags ?? [];
        $this->formNote = (string) $account->usage_note;
        $this->showEditor = true;
    }

    public function closeEditor(): void
    {
        $this->showEditor = false;
        $this->dispatch('form-clean');
    }

    public function save(AccountBalances $balances): void
    {
        Gate::authorize('screen', ['chart', $this->editing === null ? 'create' : 'edit']);

        $account = $this->editing !== null ? GlAccount::query()->whereKey($this->editing)->firstOrFail() : null;
        $used = $account !== null && $balances->isUsed($account->code);

        $data = $this->validate([
            'formCode' => $account !== null ? ['in:'.$account->code] : ['required', 'regex:/^\d{4}$/', Rule::unique('gl_accounts', 'code')],
            'formLevel' => ['required', Rule::enum(AccountLevel::class)],
            'formNameEn' => ['required', 'string', 'max:255'],
            'formNameAr' => ['required', 'string', 'max:255'],
            'formParent' => ['nullable', Rule::exists('gl_accounts', 'code')->where('level', 'header')->whereNull('deleted_at')],
            'formClass' => ['required', Rule::enum(AccountClass::class)],
            'formSide' => ['required', Rule::enum(NormalSide::class)],
            'formCurrency' => [$this->formLevel === 'posting' ? 'required' : 'nullable', Rule::in([...app(Currencies::class)->codes(), 'Any'])],
            'formCity' => ['nullable', 'string', 'max:255'],
            'formCash' => ['boolean'],
            'formStatementLine' => ['nullable', 'string', 'max:255'],
            'formTags' => ['array'],
            'formTags.*' => [Rule::in(array_keys(__('chart.tags')))],
            'formNote' => ['nullable', 'string', 'max:2000'],
        ]);

        $parent = $data['formParent'] !== '' ? GlAccount::query()->whereKey($data['formParent'])->first() : null;

        if ($parent !== null && $parent->class->value !== $data['formClass']) {
            throw ValidationException::withMessages(['formClass' => __('chart.error_class_parent')]);
        }
        if ($account !== null && $data['formParent'] === $account->code) {
            throw ValidationException::withMessages(['formParent' => __('chart.error_parent')]);
        }
        if ($account !== null && $data['formLevel'] === 'posting' && $account->children()->exists()) {
            throw ValidationException::withMessages(['formLevel' => __('chart.error_header_has_children')]);
        }
        if ($used && $data['formLevel'] === 'header') {
            throw ValidationException::withMessages(['formLevel' => __('chart.error_used_level')]);
        }
        if ($used && ($data['formClass'] !== $account->class->value || ($data['formCurrency'] ?: null) !== $account->currency)) {
            throw ValidationException::withMessages(['formClass' => __('chart.error_used_locked')]);
        }

        $isPosting = $data['formLevel'] === 'posting';

        $attributes = [
            'parent_code' => $parent?->code,
            'level' => $data['formLevel'],
            'class' => $data['formClass'],
            'name_en' => trim($data['formNameEn']),
            'name_ar' => trim($data['formNameAr']),
            'normal_side' => $data['formSide'],
            'currency' => $isPosting ? $data['formCurrency'] : null,
            'city' => $data['formCity'] !== '' ? $data['formCity'] : null,
            'is_cash' => $isPosting && $data['formCash'],
            'statement_line' => $data['formStatementLine'] !== '' ? $data['formStatementLine'] : null,
            'required_tags' => $isPosting ? array_values($data['formTags']) : [],
            'usage_note' => $data['formNote'] !== '' ? $data['formNote'] : null,
        ];

        if ($account === null) {
            GlAccount::query()->create($attributes + ['code' => $data['formCode'], 'is_active' => true]);
            $this->code = $data['formCode'];
            $this->notice = __('chart.saved_new');
        } else {
            $account->update($attributes);
            $this->notice = __('chart.saved');
        }

        $this->forgetDraft();
        $this->dispatch('form-clean');
        $this->showEditor = false;
    }

    public function toggleActive(string $code): void
    {
        Gate::authorize('screen', ['chart', 'edit']);

        $account = GlAccount::query()->findOrFail($code);
        $account->update(['is_active' => ! $account->is_active]);

        $this->notice = $account->is_active ? __('chart.reactivated') : __('chart.deactivated');
    }

    public function askDelete(string $code): void
    {
        Gate::authorize('screen', ['chart', 'delete']);

        $this->confirmDelete = $code;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->confirmDelete = null;
        $this->showDeleteConfirm = false;
    }

    public function delete(AccountBalances $balances): void
    {
        Gate::authorize('screen', ['chart', 'delete']);

        $account = GlAccount::query()->findOrFail($this->confirmDelete);
        $this->cancelDelete();

        if ($balances->isUsed($account->code)) {
            $this->notice = __('chart.error_delete_used');

            return;
        }
        if ($account->children()->exists()) {
            $this->notice = __('chart.error_delete_children');

            return;
        }

        $parent = $account->parent_code;
        // Never used, so the code is freed for good rather than kept as a soft deleted row.
        $account->forceDelete();

        $this->code = $parent;
        $this->notice = __('chart.deleted');
    }

    protected function draftFields(): array
    {
        return ['showEditor', 'formCode', 'formLevel', 'formNameEn', 'formNameAr', 'formParent', 'formClass', 'formSide', 'formCurrency', 'formCity', 'formCash', 'formStatementLine', 'formTags', 'formNote', 'editing'];
    }

    protected function draftScreen(): string
    {
        return 'chart';
    }

    protected function draftPermission(): array
    {
        return ['chart', $this->editing === null ? 'create' : 'edit'];
    }

    /**
     * The account being edited comes back only while it still exists, and the tags only as known tag names.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function restoredDraft(array $payload): void
    {
        $editing = $payload['editing'] ?? null;
        $this->editing = is_string($editing) && GlAccount::query()->whereKey($editing)->exists() ? $editing : null;

        $known = array_keys((array) __('chart.tags'));
        $this->formTags = array_values(array_filter(
            is_array($payload['formTags'] ?? null) ? $payload['formTags'] : [],
            fn (mixed $tag): bool => is_string($tag) && in_array($tag, $known, true),
        ));
    }

    /**
     * Today's estimate of an account kept in euros or another daily-valued currency: its dollars at the day's rate and
     * the gap with the books, not yet realised. Null for any other account.
     *
     * @return array{rate: string, value: string, difference: string}|null
     */
    private function estimate(string $code): ?array
    {
        $row = app(DailyValuation::class)->asAt(CarbonImmutable::today())[$code] ?? null;

        if ($row === null || $row['value'] === null) {
            return null;
        }

        return [
            'rate' => rtrim(rtrim((string) $row['rate'], '0'), '.'),
            'value' => number_format((float) $row['value'], 2),
            'difference' => number_format((float) $row['difference'], 2),
        ];
    }

    private function dateOrNull(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    public function render(AccountBalances $balances): View
    {
        $account = $this->code !== null ? GlAccount::query()->where('code', $this->code)->first() : null;

        $path = [];
        for ($step = $account; $step !== null; $step = $step->parent_code ? GlAccount::query()->where('code', $step->parent_code)->first() : null) {
            array_unshift($path, $step);
        }

        $roots = GlAccount::query()->whereNull('parent_code')->orderBy('code')->get();
        $postingCounts = GlAccount::query()->where('level', 'posting')->selectRaw('class, count(*) as total')->groupBy('class')->pluck('total', 'class');

        $listed = collect();
        if ($account === null) {
            $term = trim($this->search);
            $listed = GlAccount::query()
                ->when($this->classFilter !== '', fn ($query) => $query->where('class', $this->classFilter))
                ->when($this->postingOnly, fn ($query) => $query->where('level', 'posting'))
                ->when($term !== '', fn ($query) => $query->where(fn ($inner) => $inner
                    ->where('code', 'like', $term.'%')
                    ->orWhere('name_en', 'like', '%'.$term.'%')
                    ->orWhere('name_ar', 'like', '%'.$term.'%')))
                ->orderBy('code')
                ->get();
        }

        return view('livewire.chart', [
            'tree' => $account === null && ! $this->postingOnly ? $this->tree($listed) : [],
            'account' => $account,
            'path' => $path,
            'children' => $account ? GlAccount::query()->where('parent_code', $account->code)->orderBy('code')->get() : collect(),
            'roots' => $roots,
            'postingCounts' => $postingCounts,
            'total' => GlAccount::query()->count(),
            'listed' => $listed,
            // Net assets are computed (F-05), so 3000, 3100 and 3200 show assets minus liabilities, not what was posted.
            'balances' => app(NetAssets::class)->onChart($balances->all()),
            'computed' => NetAssets::CHART_CODES,
            'estimate' => $account !== null ? $this->estimate($account->code) : null,
            'ownCurrency' => array_map(fn (array $balance): array => $balance + [
                'amount_label' => number_format((float) $balance['amount'], 2),
                'usd_label' => number_format((float) $balance['usd'], 2),
                'rate_label' => $balance['rate'] !== null ? number_format((float) $balance['rate'], (float) $balance['rate'] >= 10 ? 2 : 4) : '—',
                'rate_unit' => app(Currencies::class)->isUsdPerUnit($balance['currency']) ? 'USD / '.$balance['currency'] : $balance['currency'].' / USD',
            ], $balances->inOwnCurrency()),
            'used' => $account !== null && $balances->isUsed($account->code),
            'editingUsed' => $this->editing !== null && $balances->isUsed($this->editing),
            'movements' => $account !== null
                ? app(AccountMovements::class)->for($account->code, $this->movAll ? null : $this->dateOrNull($this->movFrom), $this->movAll ? null : $this->dateOrNull($this->movTo))
                : null,
            'cityList' => GlCity::query()->orderBy('name')->get(),
            'cityOptions' => array_values(array_unique([...GlCity::activeNames(), ...($this->formCity !== '' ? [$this->formCity] : [])])),
            'headers' => GlAccount::query()->where('level', 'header')->orderBy('code')->get(['code', 'name_en', 'name_ar']),
            'canCreate' => Gate::allows('screen', ['chart', 'create']),
            'canEdit' => Gate::allows('screen', ['chart', 'edit']),
            'canDelete' => Gate::allows('screen', ['chart', 'delete']),
            'classes' => AccountClass::cases(),
            'sides' => NormalSide::cases(),
            'currencies' => [...app(Currencies::class)->codes(), 'Any'],
        ]);
    }

    /**
     * The listed accounts as a tree that folds like an agreement's budget (finance feedback of 2026-12-02): each
     * account under its parent, with the parents of a matching account kept so a search still shows where it sits.
     *
     * @param  Collection<int, GlAccount>  $listed
     * @return list<array{account: GlAccount, depth: int, postings: int, children: list<array<string, mixed>>}>
     */
    private function tree(Collection $listed): array
    {
        $all = GlAccount::query()->orderBy('code')->get()->keyBy('code');
        $shown = [];

        foreach ($listed as $account) {
            for ($step = $all->get($account->code); $step !== null && ! isset($shown[$step->code]); $step = $step->parent_code ? $all->get($step->parent_code) : null) {
                $shown[$step->code] = $step;
            }
        }

        $byParent = collect($shown)->sortKeys()->groupBy(fn (GlAccount $account): string => (string) $account->parent_code);

        $build = function (string $parent, int $depth) use (&$build, $byParent): array {
            return $byParent->get($parent, collect())->map(function (GlAccount $account) use (&$build, $depth): array {
                $children = $build($account->code, $depth + 1);

                return [
                    'account' => $account,
                    'depth' => $depth,
                    'postings' => $account->level === AccountLevel::Posting ? 1 : array_sum(array_column($children, 'postings')),
                    'children' => $children,
                ];
            })->values()->all();
        };

        // An account whose parent is missing from the chart still shows, at the top.
        $roots = $byParent->keys()->filter(fn (string $parent): bool => $parent === '' || ! isset($shown[$parent]))->all();

        return array_merge(...array_map(fn (string $parent): array => $build($parent, 0), array_values($roots ?: [''])));
    }
}
