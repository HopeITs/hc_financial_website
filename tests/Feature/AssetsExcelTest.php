<?php

use App\Livewire\ExcelTools;
use App\Livewire\FixedAssetsScreen;
use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Assets\FixedAssets;
use App\Services\Excel\ExcelSheet;
use App\Services\Excel\HopeWorkbook;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * Excel for the warehouses and fixed assets, and the Hope look of every Excel file (finance request of 2026-12-02).
 */

beforeEach(function () {
    createFinanceSchema();
    seedChartWithTestProjects();
    (require database_path('migrations/2026_12_03_090000_create_fixed_assets.php'))->up();
    Carbon::setTestNow('2026-12-02 10:00:00');
    $this->head = User::query()->findOrFail(createFinanceUser('Hoa', 'secret pass'));
    $this->store = app(FixedAssets::class)->saveWarehouse(null, ['name' => 'Aleppo store', 'city' => '', 'center' => 'Science Zone Aleppo', 'keeper' => 'Rami']);
});

it('imports warehouses: a known name changes it, a new one adds it', function () {
    Livewire::actingAs($this->head)->test(ExcelTools::class, ['kind' => 'warehouses'])
        ->set('rows', [
            ['row' => 2, 'cells' => ['aleppo store', '', 'Aleppo office', 'Lina', 'yes']],
            ['row' => 3, 'cells' => ['Homs store', '', 'Homs office', '', '']],
        ])
        ->call('save')->assertDispatched('excel-imported')
        ->call('export')->assertFileDownloaded('warehouses-2026-12-02.xlsx');

    expect(Warehouse::query()->count())->toBe(2)
        ->and($this->store->refresh()->keeper)->toBe('Lina')
        ->and(Warehouse::query()->where('name', 'Homs store')->value('center'))->toBe('Homs office');
});

it('imports asset kinds and refuses an account that is not a fixed-asset account', function () {
    Livewire::actingAs($this->head)->test(ExcelTools::class, ['kind' => 'asset_kinds'])
        ->set('rows', [['row' => 2, 'cells' => ['Cameras', 'كاميرات', '1111', '24', '']]])
        ->assertSee(__('assets.problem.category_account'))
        ->call('save')->assertNotDispatched('excel-imported');

    Livewire::actingAs($this->head)->test(ExcelTools::class, ['kind' => 'asset_kinds'])
        ->set('rows', [['row' => 2, 'cells' => ['Cameras', 'كاميرات', '1406', '24', '']]])
        ->call('save')->assertDispatched('excel-imported');

    expect(AssetCategory::query()->where('name_en', 'Cameras')->value('life_months'))->toBe(24);
});

it('registers fixed assets from Excel, changes one by its tag, and gives the export and template', function () {
    $kind = AssetCategory::query()->where('account_code', '1403')->value('name_en');

    Livewire::actingAs($this->head)->test(ExcelTools::class, ['kind' => 'fixed_assets'])
        ->set('rows', [['row' => 2, 'cells' => ['', 'Laptop', $kind, 'F2F', '', 'Aleppo store', '', 'SN-1', '', '2026-01-15', '1,200', 'USD', '', '', '', 'جديد', 'opening', '']]])
        ->call('save')->assertDispatched('excel-imported');

    $laptop = FixedAsset::query()->sole();
    expect($laptop->center)->toBe('Science Zone Aleppo')
        ->and($laptop->cost_usd)->toBe('1200.00')
        ->and($laptop->voucher_id)->toBeNull();

    Livewire::actingAs($this->head)->test(ExcelTools::class, ['kind' => 'fixed_assets'])
        ->set('rows', [
            ['row' => 2, 'cells' => [$laptop->tag, 'Laptop Dell', '', '', '', '', '', 'SN-9', '', '', '', '', '', '', '48', 'good', '', 'Checked']],
            ['row' => 3, 'cells' => ['FA-NONE', 'Ghost', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '']],
        ])
        ->assertSee(__('excel.bad_asset_tag', ['tag' => 'FA-NONE']))
        ->set('rows', [['row' => 2, 'cells' => [$laptop->tag, 'Laptop Dell', '', '', '', '', '', 'SN-9', '', '', '', '', '', '', '48', 'good', '', 'Checked']]])
        ->call('save')->assertDispatched('excel-imported')
        ->call('export')->assertFileDownloaded('fixed-assets-2026-12-02.xlsx')
        ->call('template')->assertFileDownloaded('fixed-assets-template.xlsx');

    expect($laptop->refresh()->name)->toBe('Laptop Dell')
        ->and($laptop->life_months)->toBe(48)
        ->and($laptop->condition)->toBe('good')
        ->and((string) $laptop->cost)->toBe('1200.00');

    Livewire::actingAs($this->head)->test(FixedAssetsScreen::class)->assertSeeHtml('data-test="excel-tools-fixed_assets"')
        ->set('tab', 'warehouses')->assertSeeHtml('data-test="excel-tools-warehouses"')
        ->set('tab', 'categories')->assertSeeHtml('data-test="excel-tools-asset_kinds"');
});

it('writes every Excel file as real tables in Hope colours that the imports still read', function () {
    $path = app(ExcelSheet::class)->write([
        'Assets' => ['headings' => ['Tag', 'Name', 'Cost'], 'rows' => [['FA-1', 'Laptop', 1200.5], ['FA-2', 'Desk', 80.0]]],
        'Empty' => ['headings' => ['Code', 'Code'], 'rows' => []],
    ], true);

    $zip = new ZipArchive;
    $zip->open($path);
    $table = (string) $zip->getFromName('xl/tables/table1.xml');
    $second = (string) $zip->getFromName('xl/tables/table2.xml');
    $styles = (string) $zip->getFromName('xl/styles.xml');
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $types = (string) $zip->getFromName('[Content_Types].xml');
    $zip->close();

    expect($table)->toContain('ref="A1:C3"')->toContain('name="Tag"')
        ->and($second)->toContain('ref="A1:B2"')->toContain('name="Code (2)"')
        ->and($styles)->toContain(HopeWorkbook::RED)
        ->and($sheet)->toContain('<tableParts count="1">')->toContain('rightToLeft="true"')
        ->and($types)->toContain('/xl/tables/table2.xml');

    $rows = app(ExcelSheet::class)->read($path, 3, 100);
    unlink($path);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['cells'])->toBe(['FA-1', 'Laptop', '1200.5']);
});
