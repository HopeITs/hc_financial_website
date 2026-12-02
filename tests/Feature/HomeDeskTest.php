<?php

use App\Enums\RoleId;
use App\Livewire\Home;
use App\Livewire\HomePanels;
use App\Models\User;
use App\Models\WebUserRole;
use App\Services\Home\Desk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The home page as a desk (finance request of 2026-12-01).
 */

beforeEach(function () {
    createFinanceSchema();
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('legacy');
    createLegacyHomeSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_create_request_module_tables.php'))->up();
    (require database_path('migrations/2026_11_24_100000_create_purchase_files.php'))->up();
    (require database_path('migrations/2026_11_25_090000_create_gl_recurring_payments_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    (require database_path('migrations/2026_12_06_090000_add_desk_layout_to_web_user_profiles.php'))->up();
    seedChartWithTestProjects();
    Carbon::setTestNow('2026-12-01 09:00:00');
});

function deskUser(RoleId $role, string $name): User
{
    $legacy = $role->isWebOnly() ? RoleId::Employee : $role;
    $id = createFinanceUser($name, 'secret pass', $legacy->name, $legacy->value);

    if ($role->isWebOnly()) {
        WebUserRole::create(['user_id' => $id, 'role_id' => $role]);
    }

    return User::query()->findOrFail($id);
}

it('gives each role a default desk of the panels it may see', function () {
    $desk = app(Desk::class);
    $fadi = deskUser(RoleId::FinancialManager, 'Fadi');
    $emp = deskUser(RoleId::Employee, 'Emp');

    expect(array_column($desk->layoutFor($fadi), 'panel'))->toContain('waiting', 'liquidity', 'rates', 'funding', 'projects')
        ->and(array_column($desk->layoutFor($emp), 'panel'))->toContain('waiting')
        ->and(array_column($desk->layoutFor($emp), 'panel'))->not->toContain('liquidity', 'projects')
        ->and($desk->allows($emp, 'projects'))->toBeFalse();
});

it('greets the person and arranges their desk: move, resize, remove, add, and back to the role\'s layout', function () {
    $fadi = deskUser(RoleId::FinancialManager, 'Fadi');
    $desk = app(Desk::class);

    $page = Livewire::actingAs($fadi)->test(Home::class)
        ->assertSee(__('home.desk.morning', ['name' => $fadi->name]))
        ->assertSeeHtml('data-test="desk-panel-waiting"')
        // The controls sit on every panel: no arranging mode to switch on first (finance feedback of 2026-12-02).
        ->assertSeeHtml('data-test="desk-tools-rates"')
        // Each panel's header bar is its drag handle, and the panel names itself for the drag script.
        ->assertSeeHtml('data-desk-panel="rates"')
        ->assertSeeHtml('data-desk-handle')
        ->assertSeeHtml('data-test="desk-corner-rates"')
        ->assertSeeHtml('data-test="desk-add-tile"')
        ->call('removePanel', 'rates')
        ->assertDontSeeHtml('data-test="desk-panel-rates"')
        ->call('openAdd')
        ->assertSet('adding', true)
        ->assertSeeHtml('data-test="desk-add-rates"')
        ->call('movePanel', 'liquidity', -1)
        ->call('setSize', 'liquidity', 'full');

    $layout = $desk->layoutFor($fadi);
    expect($layout[0])->toBe(['panel' => 'liquidity', 'size' => 'full', 'pinned' => false, 'folded' => false])
        ->and(array_column($layout, 'panel'))->not->toContain('rates');

    $page->call('addPanel', 'rates');
    expect(array_column($desk->layoutFor($fadi), 'panel'))->toContain('rates');

    // Enlarge and back: the square button toggles between the full width and the panel's usual size.
    $page->call('toggleWide', 'rates');
    expect(collect($desk->layoutFor($fadi))->firstWhere('panel', 'rates')['size'])->toBe('full');
    $page->call('toggleWide', 'rates')->call('setSize', 'rates', 'huge');
    expect(collect($desk->layoutFor($fadi))->firstWhere('panel', 'rates')['size'])->toBe('third');

    $page->call('resetDesk');
    expect($desk->layoutFor($fadi))->toBe($desk->defaultFor($fadi));
});

it('pins a panel to the top, folds one into a tile, and drags one to a new place', function () {
    $fadi = deskUser(RoleId::FinancialManager, 'Fadi');
    $desk = app(Desk::class);

    $page = Livewire::actingAs($fadi)->test(Home::class)
        ->call('togglePin', 'funding')
        ->call('toggleFold', 'rates')
        ->assertSeeHtml('data-test="desk-unfold-rates"')
        ->assertDontSeeHtml('data-test="desk-panel-rates"');

    $layout = $desk->layoutFor($fadi);
    expect($layout[0]['panel'])->toBe('funding')
        ->and($layout[0]['pinned'])->toBeTrue()
        ->and(collect($layout)->firstWhere('panel', 'rates')['folded'])->toBeTrue();

    // Open panels only: waiting is second after the pinned funding; dragged to the end it goes last of the open ones.
    $page->call('sortPanels', 'waiting', 99);
    $open = array_column(array_values(array_filter($desk->layoutFor($fadi), fn (array $entry): bool => ! $entry['folded'])), 'panel');
    expect(end($open))->toBe('waiting');

    $page->call('toggleFold', 'rates')->assertSeeHtml('data-test="desk-panel-rates"');
});

it('puts pages on the desk as cards, from the list or dragged from the menu, and only pages the role may open', function () {
    $fadi = deskUser(RoleId::FinancialManager, 'Fadi');
    $emp = deskUser(RoleId::Employee, 'Emp');
    $desk = app(Desk::class);

    Livewire::actingAs($fadi)->test(Home::class)
        ->call('addPage', 'tb')
        ->assertSeeHtml('data-test="desk-page-card-tb"')
        ->call('addPageFromUrl', url('/reports/financial-statements'))
        ->assertSeeHtml('data-test="desk-page-card-statements"')
        ->call('addPageFromUrl', 'https://example.com/nowhere')
        ->assertDispatched('desk-drop-refused');

    Livewire::actingAs($emp)->test(Home::class)->call('addPage', 'tb');

    expect(array_column($desk->layoutFor($fadi), 'panel'))->toContain('page:tb', 'page:statements')
        ->and(array_column($desk->layoutFor($emp), 'panel'))->not->toContain('page:tb');
});

it('puts a ready layout on the desk, and Undo brings back the one before', function () {
    $fadi = deskUser(RoleId::FinancialManager, 'Fadi');
    $desk = app(Desk::class);
    $before = $desk->layoutFor($fadi);

    expect($desk->readyFor($fadi))->toHaveKey('approvals');

    Livewire::actingAs($fadi)->test(Home::class)
        ->call('openAdd')
        ->assertSeeHtml('data-test="desk-ready-approvals"')
        ->call('applyLayout', 'approvals')
        ->assertSeeHtml('data-test="desk-undo"')
        ->call('undoChange')
        ->assertDontSeeHtml('data-test="desk-undo"');

    expect($desk->layoutFor($fadi))->toBe($before)
        ->and($desk->isDefault($fadi))->toBeTrue();
});

it('gives every loading panel one root tag, as Livewire needs (it failed on the server when it began with @if)', function () {
    foreach (['headline', 'recent', 'tracking'] as $panel) {
        $html = trim(view('components.home.panel-placeholder', ['panel' => $panel])->render());

        expect($html)->toStartWith('<div data-test="home-panel-placeholder">')
            ->and($html)->toEndWith('</div>');
    }
});

it('never puts on a desk a panel the role may not see', function () {
    $emp = deskUser(RoleId::Employee, 'Emp');

    Livewire::actingAs($emp)->test(Home::class)->call('addPanel', 'projects');

    expect(array_column(app(Desk::class)->layoutFor($emp), 'panel'))->not->toContain('projects');
});

it('says in one sentence when nothing waits, and lists the person\'s recent vouchers', function () {
    $ann = deskUser(RoleId::Accountant, 'Ann');
    ledgerApprovedVoucher(['preparedBy' => (int) $ann->getKey()]);

    Livewire::withoutLazyLoading()->actingAs(deskUser(RoleId::Employee, 'Emp'))->test(HomePanels::class, ['panel' => 'headline'])
        ->assertSee(__('home.desk.all_clear'));

    Livewire::withoutLazyLoading()->actingAs($ann)->test(HomePanels::class, ['panel' => 'recent'])
        ->assertSeeHtml('data-test="home-recent"')
        ->assertSee('ACN grant');
});
