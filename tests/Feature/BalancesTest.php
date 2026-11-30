<?php

use App\Enums\RoleId;
use App\Livewire\BalancesScreen;
use App\Models\User;
use App\Services\Ledger\BalancesOverview;
use App\Services\Ledger\PostVoucher;
use Carbon\CarbonImmutable;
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
});

it('shows each project\'s balance from approved vouchers only', function () {
    ledgerApprovedVoucher();
    app(PostVoucher::class)->post(ledgerReceipt());

    $rows = app(BalancesOverview::class)->projects(CarbonImmutable::parse('2026-12-31'), null);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['code' => 'F2F', 'income' => '100.00', 'expenses' => '0.00', 'balance' => '100.00']);

    expect(app(BalancesOverview::class)->projects(CarbonImmutable::parse('2026-03-09'), null))->toBe([]);
});

it('opens the balances page on each tab for those who see the reports, and limits the projects to theirs', function () {
    ledgerApprovedVoucher();
    $fadi = User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));

    $page = Livewire::actingAs($fadi)->test(BalancesScreen::class)
        ->set('date', '2026-12-31')
        ->assertSeeHtml('data-test="balances-projects"')
        ->assertSee('F2F');

    foreach (['instalments', 'funds', 'cash'] as $tab) {
        $page->set('tab', $tab)->assertOk();
    }

    $page->set('tab', 'cash')->assertSeeHtml('data-test="balance-cash-1111"');

    expect(app(BalancesOverview::class)->projects(CarbonImmutable::parse('2026-12-31'), ['OTHER']))->toBe([]);
});
