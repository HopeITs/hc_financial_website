<?php

namespace App\Services\Excel\Datasets;

use App\Models\AssetCategory;
use App\Models\GlAccount;
use App\Models\User;
use App\Services\Assets\FixedAssets;
use App\Services\Entries\EntryException;
use App\Services\Excel\ExcelDataset;
use App\Services\Excel\ExcelException;
use Illuminate\Support\Facades\Gate;

/**
 * The kinds of asset to and from Excel (finance request of 2026-12-02): one kind per row, known by its English name
 * (or its Arabic one when it has no English name). It takes a fixed-asset account (14xx) and a useful life in months.
 */
class AssetCategoriesExcel extends ExcelDataset
{
    use ReadsYesNo;

    public function __construct(private readonly FixedAssets $assets) {}

    public function screen(): string
    {
        return 'assets';
    }

    public function importAction(): string
    {
        return 'edit';
    }

    public function fileName(): string
    {
        return 'asset-kinds';
    }

    public function columns(): array
    {
        return ['name_en', 'name_ar', 'account', 'life_months', 'active'];
    }

    public function exportRows(array $context): iterable
    {
        foreach (AssetCategory::query()->orderBy('name_en')->get() as $category) {
            yield [$category->name_en, $category->name_ar, $category->account_code, $category->life_months, $category->active ? 1 : 0];
        }
    }

    public function exampleRows(array $context): array
    {
        return [['IT equipment', 'أجهزة حاسوب', '1403', 36, 1], ['Furniture', 'أثاث', '1402', 60, 1]];
    }

    public function referenceSheets(array $context): array
    {
        return [
            __('excel.sheet.asset_accounts') => [
                'headings' => [__('excel.col.account'), __('excel.col.name_en'), __('excel.col.name_ar')],
                'rows' => $this->accounts()->map(fn (GlAccount $account): array => [$account->code, $account->name_en, $account->name_ar])->all(),
            ],
        ];
    }

    protected function check(array $cells, array $before, User $user, array $context): array
    {
        $problems = [];
        $existing = $this->existing($cells);

        if ($cells['name_en'] === '' && $cells['name_ar'] === '') {
            $problems[] = __('assets.problem.category_name');
        }

        if (! $this->accounts()->contains('code', $cells['account'])) {
            $problems[] = __('assets.problem.category_account');
        }

        if (! ctype_digit($cells['life_months']) || (int) $cells['life_months'] < 1 || (int) $cells['life_months'] > 600) {
            $problems[] = __('assets.problem.life');
        }

        if ($this->yesNo($cells['active'], true) === null) {
            $problems[] = __('excel.bad_yes_no', ['column' => __('excel.col.active')]);
        }

        $key = mb_strtolower($cells['name_en'] !== '' ? $cells['name_en'] : $cells['name_ar']);
        if ($key !== '' && in_array($key, array_map(fn (array $earlier): string => mb_strtolower($earlier['name_en'] !== '' ? $earlier['name_en'] : $earlier['name_ar']), $before), true)) {
            $problems[] = __('excel.twice');
        }

        if ($existing !== null && ! Gate::forUser($user)->allows('screen', ['assets', 'edit'])) {
            $problems[] = __('excel.no_update_right');
        }

        return ['action' => $existing !== null ? 'update' : 'new', 'problems' => $problems];
    }

    protected function saveRow(array $cells, User $user, array $context): void
    {
        try {
            $this->assets->saveCategory($this->existing($cells), [
                'name_en' => $cells['name_en'], 'name_ar' => $cells['name_ar'], 'account_code' => $cells['account'],
                'life_months' => $cells['life_months'], 'active' => $this->yesNo($cells['active'], true) ? '1' : '0',
            ]);
        } catch (EntryException $refused) {
            throw new ExcelException($refused->problems);
        }
    }

    /** @param  array<string, string>  $cells */
    private function existing(array $cells): ?AssetCategory
    {
        if ($cells['name_en'] !== '') {
            return AssetCategory::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($cells['name_en'])])->first();
        }

        return $cells['name_ar'] === '' ? null : AssetCategory::query()->where('name_ar', $cells['name_ar'])->first();
    }

    /** @return \Illuminate\Support\Collection<int, GlAccount> the fixed-asset accounts a kind can take (14xx, not 1490) */
    private function accounts()
    {
        return GlAccount::query()->where('level', 'posting')->where('code', 'like', '14%')->where('code', '!=', FixedAssets::ACCUMULATED)->orderBy('code')->get();
    }
}
