<?php

use App\Enums\RoleId;
use App\Livewire\ContractPage;
use App\Livewire\DailyCashCount;
use App\Livewire\ExcelTools;
use App\Models\CashCount;
use App\Models\Contract;
use App\Models\ContractInstalment;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlProject;
use App\Models\User;
use App\Models\WebUserRole;
use App\Services\Treasury\CashCounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_create_request_module_tables.php'))->up();
    (require database_path('migrations/2026_11_24_100000_create_purchase_files.php'))->up();
    (require database_path('migrations/2026_11_25_090000_create_gl_recurring_payments_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    seedChartWithTestProjects();
    Carbon::setTestNow('2026-11-20 10:00:00');
});

function dsUser(RoleId $role, string $name): User
{
    $legacy = $role->isWebOnly() ? RoleId::Employee : $role;
    $id = createFinanceUser($name, 'secret pass', $legacy->name, $legacy->value);

    if ($role->isWebOnly()) {
        WebUserRole::create(['user_id' => $id, 'role_id' => $role]);
    }

    return User::query()->findOrFail($id);
}

/** A draft euro agreement with two instalments. */
function dsAgreement(): Contract
{
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas Poland', 'name_ar' => 'كاريتاس', 'type' => 'church_agency', 'is_active' => true]);
    $contract = Contract::query()->create([
        'number' => 'CON-2026-001', 'donor_id' => $donor->id, 'title' => 'Education 2026', 'signed_on' => '2026-03-01', 'starts_on' => '2026-03-01', 'ends_on' => '2027-02-28',
        'currency' => 'EUR', 'amount' => '10000', 'fixed_rate' => '1.15', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => 1,
    ]);
    ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'F2F', 'amount' => '10000']);
    ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => 1, 'due_on' => '2026-03-01', 'amount' => '6000', 'is_conditional' => false]);
    ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => 2, 'due_on' => '2026-09-01', 'amount' => '4000', 'is_conditional' => false]);

    return $contract;
}

it('changes an instalment from the agreement page while the agreement is not approved', function () {
    $contract = dsAgreement();
    $ann = dsUser(RoleId::Accountant, 'Ann');
    $second = $contract->instalments()->where('number', 2)->firstOrFail();

    Livewire::actingAs($ann)->test(ContractPage::class, ['contract' => $contract])
        ->set('tab', 'instalments')
        ->call('editInstalment', $second->id)
        ->assertSet('instalmentAmount', '4000.00')
        ->assertSeeHtml('data-test="save-instalment"')
        ->set('instalmentAmount', '3500')->set('instalmentDue', '2026-10-01')
        ->call('addInstalment')
        ->assertSee(__('contracts.instalment_saved'));

    expect($second->refresh())->toMatchArray(['amount' => '3500.00', 'number' => 2])
        ->and($second->due_on->toDateString())->toBe('2026-10-01')
        ->and($contract->instalments()->count())->toBe(2);

    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    Livewire::actingAs($ann)->test(ContractPage::class, ['contract' => $contract])
        ->call('editInstalment', $second->id)
        ->assertSee(__('contracts.problem_locked'))
        ->assertSet('editingInstalment', null);
});

it('imports an agreement\'s instalments: a known number changes it, a new one adds it; nothing once approved', function () {
    $contract = dsAgreement();
    $ann = dsUser(RoleId::Accountant, 'Ann');
    $rows = [
        ['row' => 2, 'cells' => ['2', '2026-09-15', '3000', 'no', '']],
        ['row' => 3, 'cells' => ['', '2026-12-01', '1000', 'yes', 'After the final report']],
    ];

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'instalments', 'context' => ['contract' => $contract->id]])
        ->set('rows', [...$rows, ['row' => 4, 'cells' => ['x', 'soon', '-5', 'maybe', '']]])
        ->assertSee(__('excel.bad_number'))
        ->call('save')->assertNotDispatched('excel-imported');

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'instalments', 'context' => ['contract' => $contract->id]])
        ->set('rows', $rows)->call('save')->assertDispatched('excel-imported')
        ->call('export')->assertFileDownloaded('instalments-2026-11-20.xlsx');

    expect($contract->instalments()->get()->map(fn (ContractInstalment $instalment): array => [$instalment->number, $instalment->due_on->toDateString(), (string) $instalment->amount, $instalment->is_conditional])->all())->toBe([
        [1, '2026-03-01', '6000.00', false],
        [2, '2026-09-15', '3000.00', false],
        [3, '2026-12-01', '1000.00', true],
    ]);

    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'instalments', 'context' => ['contract' => $contract->id]])
        ->set('rows', $rows)->assertSee(__('contracts.problem_locked'))->call('save')->assertNotDispatched('excel-imported');
});

it('exports the agreements (which now import too), and the open advances with no import for them', function () {
    dsAgreement();
    $fadi = dsUser(RoleId::FinancialManager, 'Fadi');

    Livewire::actingAs($fadi)->test(ExcelTools::class, ['kind' => 'agreements'])
        ->assertSeeHtml('data-test="excel-export-agreements"')
        ->assertSeeHtml('data-test="excel-import-agreements"')
        ->call('export')->assertFileDownloaded('agreements-2026-11-20.xlsx');

    Livewire::actingAs(dsUser(RoleId::Accountant, 'Ann'))->test(ExcelTools::class, ['kind' => 'advances'])
        ->assertDontSeeHtml('data-test="excel-import-advances"')
        ->call('export')->assertFileDownloaded('open-advances-2026-11-20.xlsx');
});

it('deletes a count until its adjustment voucher is made', function () {
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-11-10')]);
    $ann = dsUser(RoleId::Accountant, 'Ann');
    $counts = app(CashCounts::class);
    $today = CarbonImmutable::today();
    $counts->save($today, '1111', '95', 'Short', $ann);

    Livewire::actingAs($ann)->test(DailyCashCount::class)
        ->call('removeCount', '1111')
        ->assertSee(__('treasury.count_removed', ['account' => '1111']));

    expect(CashCount::query()->count())->toBe(0);

    $counts->save($today, '1111', '95', 'Short', $ann);
    $counts->adjust($today, '1111', $ann);

    Livewire::actingAs($ann)->test(DailyCashCount::class)->call('removeCount', '1111')->assertSeeHtml('data-test="problems"');

    expect(CashCount::query()->count())->toBe(1);
});

it('imports a day\'s count from Excel, skipping the accounts left empty', function () {
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-11-10')]);
    $ann = dsUser(RoleId::Accountant, 'Ann');
    $context = ['day' => '2026-11-20', 'city' => 'Aleppo'];

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'cash_counts', 'context' => $context])
        ->call('template')->assertFileDownloaded('cash-count-template.xlsx')
        ->set('rows', [
            ['row' => 2, 'cells' => ['1111', '100', '']],
            ['row' => 3, 'cells' => ['1112', '', '']],
            ['row' => 4, 'cells' => ['9999', '5', '']],
        ])
        ->assertSee(__('excel.bad_cash_account', ['account' => '9999']))
        ->call('save')->assertNotDispatched('excel-imported')
        ->set('rows', [
            ['row' => 2, 'cells' => ['1111', '100', '']],
            ['row' => 3, 'cells' => ['1112', '', '']],
        ])
        ->call('save')->assertDispatched('excel-imported');

    expect(CashCount::query()->pluck('counted', 'account_code')->map(fn ($counted) => (string) $counted)->all())->toBe(['1111' => '100.00']);
});

it('imports agreements with their projects from Excel, archive ones included, and changes only unapproved ones', function () {
    (require database_path('migrations/2026_12_04_090000_add_programs_and_archive_to_agreements.php'))->up();
    $existing = dsAgreement();
    $ann = dsUser(RoleId::Accountant, 'Ann');
    $rows = [
        ['row' => 2, 'cells' => ['', 'Old shelter agreement', 'CARPL', 'OLD-7', 'EUR', '50000', '1.08', '2023-03-01', '2023-04-01', '2024-03-31', 'restricted', 'yes']],
        ['row' => 3, 'cells' => ['CON-2026-001', 'Education 2026 (renamed)', 'CARPL', '', 'EUR', '12000', '1.15', '', '2026-03-01', '2027-02-28', '', 'no']],
    ];
    $projects = [
        ['row' => 2, 'cells' => ['Old shelter agreement', 'SHELTER-OLD', 'Shelter 2023', '', '', '50000']],
        ['row' => 3, 'cells' => ['CON-2026-001', 'F2F', '', '', '', '12000']],
    ];

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreements'])
        ->set('rows', [...$rows, ['row' => 4, 'cells' => ['', '', 'NOPE', '', 'EUR', '0', '', 'soon', '2026-01-01', '2025-01-01', 'other', 'maybe']]])
        ->assertSee(__('excel.bad_donor', ['donor' => 'NOPE']))
        ->assertSee(__('excel.bad_restriction'))
        ->call('save')->assertNotDispatched('excel-imported');

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreements'])
        ->set('extra', $projects)->set('rows', $rows)->call('save')->assertDispatched('excel-imported');

    $archive = Contract::query()->where('title', 'Old shelter agreement')->sole();

    expect($archive->isArchive())->toBeTrue()
        ->and($archive->number)->toBe('CON-2023-001')
        ->and($archive->status->value)->toBe('draft')
        ->and($archive->projects()->sole()->project_code)->toBe('SHELTER-OLD')
        ->and(GlProject::query()->findOrFail('SHELTER-OLD')->donor_currency)->toBe('EUR')
        ->and($existing->refresh()->title)->toBe('Education 2026 (renamed)')
        ->and((string) $existing->projects()->sole()->amount)->toBe('12000.00');

    $existing->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreements'])
        ->set('rows', [$rows[1]])->assertSee(__('contracts.problem_locked'))->call('save')->assertNotDispatched('excel-imported');
});

it('refuses agreement projects that name no agreement of the file', function () {
    dsAgreement();

    Livewire::actingAs(dsUser(RoleId::Accountant, 'Ann'))->test(ExcelTools::class, ['kind' => 'agreements'])
        ->set('extra', [['row' => 2, 'cells' => ['Nobody', 'X1', 'X', '', '', '5']]])
        ->set('rows', [['row' => 2, 'cells' => ['', 'New one', 'CARPL', '', 'USD', '10', '', '', '2026-01-01', '2026-12-31', '', '']]])
        ->call('save')->assertNotDispatched('excel-imported');

    expect(Contract::query()->where('title', 'New one')->exists())->toBeFalse();
});

it('imports an agreement\'s projects from its page: links a known project, creates a new one, refuses once approved', function () {
    (require database_path('migrations/2026_12_04_090000_add_programs_and_archive_to_agreements.php'))->up();
    $contract = dsAgreement();
    $ann = dsUser(RoleId::Accountant, 'Ann');

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreement_projects', 'context' => ['contract' => $contract->id]])
        ->set('rows', [['row' => 2, 'cells' => ['NEW-1', '', '', '', '100']]])
        ->assertSee(__('excel.project_name_needed', ['code' => 'NEW-1']))
        ->call('save')->assertNotDispatched('excel-imported');

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreement_projects', 'context' => ['contract' => $contract->id]])
        ->set('rows', [['row' => 2, 'cells' => ['F2F', '', '', '', '6000']], ['row' => 3, 'cells' => ['new-1', 'Water points', '', '', '4000']]])
        ->call('save')->assertDispatched('excel-imported');

    expect($contract->projects()->orderBy('project_code')->pluck('amount', 'project_code')->map(fn ($amount): string => (string) $amount)->all())
        ->toBe(['F2F' => '6000.00', 'NEW-1' => '4000.00']);

    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    Livewire::actingAs($ann)->test(ExcelTools::class, ['kind' => 'agreement_projects', 'context' => ['contract' => $contract->id]])
        ->set('rows', [['row' => 2, 'cells' => ['F2F', '', '', '', '1']]])->assertSee(__('contracts.problem_locked'));
});
