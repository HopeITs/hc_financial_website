<?php

namespace App\Services\Excel\Datasets;

use App\Models\GlCity;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Assets\FixedAssets;
use App\Services\Entries\EntryException;
use App\Services\Excel\ExcelDataset;
use App\Services\Excel\ExcelException;
use Illuminate\Support\Facades\Gate;

/**
 * The warehouses to and from Excel (finance request of 2026-12-02): one warehouse per row, known by its name. A name
 * already in the list changes that warehouse; a new name adds one. Active is yes or no; empty is yes.
 */
class WarehousesExcel extends ExcelDataset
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
        return 'warehouses';
    }

    public function columns(): array
    {
        return ['name', 'city', 'center', 'keeper', 'active'];
    }

    public function exportRows(array $context): iterable
    {
        foreach (Warehouse::query()->orderBy('name')->get() as $warehouse) {
            yield [$warehouse->name, (string) $warehouse->city, (string) $warehouse->center, (string) $warehouse->keeper, $warehouse->active ? 1 : 0];
        }
    }

    public function exampleRows(array $context): array
    {
        return [['Aleppo main store', GlCity::query()->where('is_active', true)->orderBy('name')->value('name') ?? 'Aleppo', 'Aleppo office', 'Store keeper', 1]];
    }

    public function referenceSheets(array $context): array
    {
        return [
            __('excel.sheet.cities') => [
                'headings' => [__('excel.col.city')],
                'rows' => array_map(fn (string $city): array => [$city], GlCity::activeNames()),
            ],
        ];
    }

    protected function check(array $cells, array $before, User $user, array $context): array
    {
        $problems = [];
        $existing = $this->existing($cells['name']);

        if ($cells['name'] === '' || mb_strlen($cells['name']) > 255) {
            $problems[] = __('assets.problem.warehouse_name');
        }

        if ($cells['city'] !== '' && ! in_array($cells['city'], GlCity::activeNames(), true)) {
            $problems[] = __('excel.bad_city', ['city' => $cells['city']]);
        }

        if ($this->yesNo($cells['active'], true) === null) {
            $problems[] = __('excel.bad_yes_no', ['column' => __('excel.col.active')]);
        }

        if ($cells['name'] !== '' && in_array(mb_strtolower($cells['name']), array_map(fn (array $earlier): string => mb_strtolower($earlier['name']), $before), true)) {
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
            $this->assets->saveWarehouse($this->existing($cells['name']), [
                'name' => $cells['name'], 'city' => $cells['city'], 'center' => $cells['center'], 'keeper' => $cells['keeper'],
                'active' => $this->yesNo($cells['active'], true) ? '1' : '0',
            ]);
        } catch (EntryException $refused) {
            throw new ExcelException($refused->problems);
        }
    }

    private function existing(string $name): ?Warehouse
    {
        return $name === '' ? null : Warehouse::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
    }
}
