<?php

namespace App\Services\Excel\Datasets;

use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Models\GlProject;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Assets\FixedAssets;
use App\Services\Entries\EntryException;
use App\Services\Excel\ExcelDataset;
use App\Services\Excel\ExcelException;
use App\Services\Projects\ProjectAccess;
use Carbon\CarbonImmutable;

/**
 * The fixed-asset register to and from Excel (finance request of 2026-12-02). One asset per row:
 *
 *  - a row with no tag registers a new asset, as the register's form does: already owned (no voucher) or a gift in
 *    kind (its donation voucher is made at once). Assets bought through a purchase file are registered from it.
 *  - a row with the tag of an asset changes the details that make no voucher: name, serial, description, center,
 *    salvage, life, condition and notes. Its cost, kind, project and date stay as booked.
 *
 * The kind and the warehouse are given by name; the condition and the source by key or by name in either language.
 * Only the projects the person may open are taken. The export also says where each asset stands and its book value.
 */
class FixedAssetsExcel extends ExcelDataset
{
    public function __construct(
        private readonly FixedAssets $assets,
        private readonly ProjectAccess $access,
    ) {}

    public function screen(): string
    {
        return 'assets';
    }

    public function fileName(): string
    {
        return 'fixed-assets';
    }

    public function columns(): array
    {
        return [
            'tag', 'name', 'category', 'project', 'center', 'warehouse', 'custodian', 'serial', 'description', 'acquired_on',
            'cost', 'currency', 'rate', 'salvage', 'life_months', 'condition', 'source', 'notes',
        ];
    }

    public function exportColumns(): array
    {
        return [...$this->columns(), 'status', 'cost_usd', 'book_value'];
    }

    public function exportRows(array $context): iterable
    {
        $user = auth()->user();
        $limit = $user instanceof User ? $this->access->limitedTo($user) : [];
        $assets = FixedAsset::query()->with(['category', 'warehouse'])
            ->when($limit !== null, fn ($query) => $query->whereIn('project_code', $limit ?? []))
            ->orderBy('tag')->get();

        foreach ($assets as $asset) {
            yield [
                $asset->tag, $asset->name, (string) $asset->category?->name_en, $asset->project_code, (string) $asset->center,
                (string) $asset->warehouse?->name, (string) $asset->custodian, (string) $asset->serial, (string) $asset->description,
                $asset->acquired_on->toDateString(), (float) $asset->cost, $asset->currency, (float) $asset->rate, (float) $asset->salvage_usd,
                $asset->life_months, $asset->condition, $asset->source, (string) $asset->notes,
                __('assets.statuses.'.$asset->status), (float) $asset->cost_usd, (float) $this->assets->bookValue($asset),
            ];
        }
    }

    public function exampleRows(array $context): array
    {
        $category = AssetCategory::query()->where('active', true)->orderBy('name_en')->first();
        $warehouse = Warehouse::query()->where('active', true)->orderBy('name')->first();
        $project = GlProject::query()->orderByDesc('is_general_account')->orderBy('code')->value('code');

        return [[
            '', 'Laptop', $category?->name_en ?? 'IT equipment', $project ?? 'PROJECT', $warehouse?->center ?? 'Aleppo office', $warehouse?->name ?? '',
            '', 'SN-0001', '', CarbonImmutable::today()->toDateString(), 750, 'USD', 1, 0, '', 'new', 'opening', '',
        ]];
    }

    public function referenceSheets(array $context): array
    {
        $conditions = array_map(fn (string $key): array => [$key, __('assets.conditions.'.$key, [], 'en'), __('assets.conditions.'.$key, [], 'ar')], FixedAsset::CONDITIONS);
        $sources = array_map(fn (string $key): array => [$key, __('assets.sources.'.$key, [], 'en'), __('assets.sources.'.$key, [], 'ar')], ['opening', 'donation']);

        return [
            __('excel.sheet.asset_kinds') => [
                'headings' => [__('excel.col.name_en'), __('excel.col.name_ar'), __('excel.col.account'), __('excel.col.life_months')],
                'rows' => AssetCategory::query()->where('active', true)->orderBy('name_en')->get()
                    ->map(fn (AssetCategory $category): array => [$category->name_en, $category->name_ar, $category->account_code, $category->life_months])->all(),
            ],
            __('excel.sheet.warehouses') => [
                'headings' => [__('excel.col.name'), __('excel.col.city'), __('excel.col.center')],
                'rows' => Warehouse::query()->where('active', true)->orderBy('name')->get()
                    ->map(fn (Warehouse $warehouse): array => [$warehouse->name, (string) $warehouse->city, (string) $warehouse->center])->all(),
            ],
            __('excel.sheet.projects') => [
                'headings' => [__('excel.col.project'), __('excel.col.name')],
                'rows' => GlProject::query()->inUse()->orderBy('code')->get(['code', 'name'])->map(fn (GlProject $project): array => [$project->code, (string) $project->name])->all(),
            ],
            __('excel.sheet.conditions') => [
                'headings' => [__('excel.col.condition'), __('excel.col.name_en'), __('excel.col.name_ar')],
                'rows' => $conditions,
            ],
            __('excel.sheet.asset_sources') => [
                'headings' => [__('excel.col.source'), __('excel.col.name_en'), __('excel.col.name_ar')],
                'rows' => $sources,
            ],
        ];
    }

    protected function check(array $cells, array $before, User $user, array $context): array
    {
        $existing = $this->existing($cells['tag']);
        $problems = [];

        if ($cells['tag'] !== '' && $existing === null) {
            $problems[] = __('excel.bad_asset_tag', ['tag' => $cells['tag']]);
        }

        if ($cells['name'] === '') {
            $problems[] = __('assets.problem.name');
        }

        if ($this->condition($cells['condition']) === null) {
            $problems[] = __('excel.bad_asset_condition');
        }

        if ($this->isNumber($cells['salvage'], true) === false) {
            $problems[] = __('assets.problem.salvage');
        }

        if ($cells['life_months'] !== '' && (! ctype_digit($cells['life_months']) || (int) $cells['life_months'] < 1)) {
            $problems[] = __('assets.problem.life');
        }

        if ($existing === null) {
            if ($this->category($cells['category']) === null) {
                $problems[] = __('assets.problem.category');
            }

            if (! GlProject::query()->whereKey($cells['project'])->exists() || ! $this->access->canOpen($user, $cells['project'])) {
                $problems[] = __('assets.problem.project');
            }

            if ($cells['warehouse'] !== '' && $this->warehouse($cells['warehouse']) === null) {
                $problems[] = __('assets.problem.warehouse');
            }

            if ($cells['center'] === '' && $this->warehouse($cells['warehouse'])?->center === null) {
                $problems[] = __('assets.problem.center');
            }

            if (! $this->isDay($cells['acquired_on'])) {
                $problems[] = __('assets.problem.date');
            }

            if ($this->isNumber($cells['cost'], false) !== true) {
                $problems[] = __('assets.problem.cost');
            }

            if (! in_array(strtoupper($cells['currency'] !== '' ? $cells['currency'] : 'USD'), ['USD', 'SYP', 'EUR'], true)) {
                $problems[] = __('excel.bad_currency', ['currency' => $cells['currency'], 'allowed' => 'USD, SYP, EUR']);
            }

            if ($this->source($cells['source']) === null) {
                $problems[] = __('excel.bad_asset_source');
            }
        } elseif (! $this->access->canOpen($user, $existing->project_code)) {
            $problems[] = __('assets.problem.project');
        }

        if ($cells['tag'] !== '' && in_array(mb_strtoupper($cells['tag']), array_map(fn (array $earlier): string => mb_strtoupper($earlier['tag']), $before), true)) {
            $problems[] = __('excel.twice');
        }

        return ['action' => $existing !== null ? 'update' : 'new', 'problems' => $problems];
    }

    protected function saveRow(array $cells, User $user, array $context): void
    {
        $existing = $this->existing($cells['tag']);

        try {
            if ($existing !== null) {
                $this->assets->update($existing, [
                    'name' => $cells['name'], 'serial' => $cells['serial'], 'description' => $cells['description'],
                    'center' => $cells['center'], 'salvage' => $cells['salvage'] !== '' ? str_replace(',', '', $cells['salvage']) : (string) $existing->salvage_usd,
                    'life_months' => $cells['life_months'] !== '' ? $cells['life_months'] : (string) $existing->life_months,
                    'condition' => (string) $this->condition($cells['condition']), 'notes' => $cells['notes'],
                ]);

                return;
            }

            $this->assets->register($user, [
                'source' => (string) $this->source($cells['source']), 'name' => $cells['name'], 'category' => (string) $this->category($cells['category'])?->id,
                'project' => $cells['project'], 'center' => $cells['center'], 'warehouse' => (string) ($this->warehouse($cells['warehouse'])?->id ?? ''),
                'custodian' => $cells['custodian'], 'serial' => $cells['serial'], 'description' => $cells['description'], 'acquired_on' => $cells['acquired_on'],
                'cost' => str_replace(',', '', $cells['cost']), 'currency' => strtoupper($cells['currency'] !== '' ? $cells['currency'] : 'USD'),
                'rate' => str_replace(',', '', $cells['rate']), 'salvage' => str_replace(',', '', $cells['salvage']), 'life_months' => $cells['life_months'],
                'condition' => (string) $this->condition($cells['condition']), 'notes' => $cells['notes'],
            ]);
        } catch (EntryException $refused) {
            throw new ExcelException($refused->problems);
        }
    }

    private function existing(string $tag): ?FixedAsset
    {
        return $tag === '' ? null : FixedAsset::query()->where('tag', trim($tag))->first();
    }

    /** The kind by its English or Arabic name, or its number. */
    private function category(string $text): ?AssetCategory
    {
        $text = mb_strtolower(trim($text));

        return $text === '' ? null : AssetCategory::query()->get()->first(fn (AssetCategory $category): bool => in_array($text, [mb_strtolower($category->name_en), mb_strtolower($category->name_ar), (string) $category->id], true));
    }

    /** The warehouse by its name, or its number. */
    private function warehouse(string $text): ?Warehouse
    {
        $text = mb_strtolower(trim($text));

        return $text === '' ? null : Warehouse::query()->get()->first(fn (Warehouse $warehouse): bool => in_array($text, [mb_strtolower($warehouse->name), (string) $warehouse->id], true));
    }

    /** The condition by its key or its name in either language; empty is new. */
    private function condition(string $text): ?string
    {
        return $this->keyOf($text, FixedAsset::CONDITIONS, 'assets.conditions.', 'new');
    }

    /** Already owned or a gift in kind, by key or name; empty is already owned. */
    private function source(string $text): ?string
    {
        return $this->keyOf($text, ['opening', 'donation'], 'assets.sources.', 'opening');
    }

    /** @param  list<string>  $keys */
    private function keyOf(string $text, array $keys, string $lang, string $empty): ?string
    {
        $text = mb_strtolower(trim($text));
        if ($text === '') {
            return $empty;
        }

        foreach ($keys as $key) {
            if (in_array($text, [$key, mb_strtolower(__($lang.$key, [], 'en')), mb_strtolower(__($lang.$key, [], 'ar'))], true)) {
                return $key;
            }
        }

        return null;
    }

    /** True for a number above zero (or zero when allowed), null for an empty cell, false otherwise. */
    private function isNumber(string $text, bool $zero): ?bool
    {
        $text = str_replace(',', '', trim($text));
        if ($text === '') {
            return null;
        }

        return is_numeric($text) && ((float) $text > 0 || ($zero && (float) $text === 0.0));
    }

    private function isDay(string $text): bool
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : false;

        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $text;
    }
}
