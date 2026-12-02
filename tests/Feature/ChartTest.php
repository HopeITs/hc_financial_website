<?php

use App\Enums\RoleId;
use App\Livewire\Chart;
use App\Models\GlAccount;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    createLegacyHomeSchema();
    seedChartWithTestProjects();
});

function chartUser(RoleId $role = RoleId::HeadOffice): User
{
    return User::query()->findOrFail(createFinanceUser('chart'.$role->value, 'secret pass', $role->name, $role->value));
}

it('seeds the mockup chart: five roots, every parent present', function () {
    expect(GlAccount::query()->count())->toBe(136)
        ->and(GlAccount::query()->whereNull('parent_code')->pluck('code')->all())->toBe(['1000', '2000', '3000', '4000', '5000'])
        ->and(GlAccount::query()->whereNotNull('parent_code')->whereNotIn('parent_code', GlAccount::query()->select('code'))->count())->toBe(0)
        ->and(GlAccount::query()->where('code', '1111')->value('name_en'))->toBe('Aleppo main safe – USD')
        ->and(GlAccount::query()->where('code', '1171')->value('name_en'))->toBe('Fransabank – USD');
});

it('can be seeded twice without duplicates', function () {
    seedChartWithTestProjects();

    expect(GlAccount::query()->count())->toBe(136);
});

it('shows the five classes on the chart screen', function () {
    $this->actingAs(chartUser())->get('/chart')
        ->assertOk()
        ->assertSee('ASSETS')
        ->assertSee('EXPENSES');
});

it('shows one account with its rules, tags and the accounts below it', function () {
    $this->actingAs(chartUser())->get('/chart?account=1101')
        ->assertOk()
        ->assertSee('Cash – USD')
        ->assertSee('Aleppo main safe – USD')
        ->assertSee('النقد – دولار أمريكي');

    $this->actingAs(chartUser())->get('/chart?account=1111')
        ->assertOk()
        ->assertSee('Physical US dollars in the Aleppo safe')
        ->assertSee('Fund source');
});

it('puts only the chart tree in the sidebar and the other groups in the top bar', function () {
    $html = $this->actingAs(chartUser())->get('/chart')->getContent();

    expect($html)->toContain('data-test="chart-tree"')
        ->and($html)->toContain('data-test="menu-entries"')
        ->and($html)->toContain('data-test="menu-reports"')
        ->and($html)->not->toContain('data-test="menu-chart"');
});

it('has an arrow to hide the chart tree and one to show it again, remembered before the first paint', function () {
    $html = $this->actingAs(chartUser())->get('/chart')->getContent();

    expect($html)->toContain('data-test="tree-close"')
        ->and($html)->toContain('data-test="tree-open"')
        ->and($html)->toContain(__('chart.close_tree'))
        ->and($html)->toContain("localStorage.getItem('sidebar-collapsed')");
});

it('opens the chart for the roles that have it and refuses the others', function () {
    foreach ([RoleId::HeadOffice, RoleId::FinancialManager, RoleId::Accountant] as $role) {
        $this->actingAs(chartUser($role))->get('/chart')->assertOk();
    }

    $this->actingAs(chartUser(RoleId::Cashier))->get('/chart')->assertForbidden();
});

it('ignores an unknown account code', function () {
    Livewire::actingAs(chartUser())->withQueryParams(['account' => '9999'])->test(Chart::class)->assertOk();
});

it('hands the accounts to the sidebar tree as data', function () {
    $html = $this->actingAs(chartUser())->get('/chart')->getContent();

    expect($html)->not->toContain('@js(')
        ->and($html)->toContain('Aleppo main safe')
        ->and($html)->toContain('1111');
});

it('folds the chart into a tree, and a search keeps the path down to what it finds', function () {
    $flatten = function (array $nodes) use (&$flatten): array {
        $codes = [];
        foreach ($nodes as $node) {
            $codes = [...$codes, $node['account']->code, ...$flatten($node['children'])];
        }

        return $codes;
    };

    $page = Livewire::actingAs(chartUser())->test(Chart::class)
        ->assertSeeHtml('data-test="chart-node-1000"')
        ->assertSeeHtml('data-test="row-1111"')
        ->assertViewHas('tree', fn (array $tree): bool => array_map(fn (array $node): string => $node['account']->code, $tree) === ['1000', '2000', '3000', '4000', '5000']);

    $page->set('search', 'Aleppo main safe')
        ->assertViewHas('tree', fn (array $tree): bool => in_array('1000', $flatten($tree), true)
            && in_array('1111', $flatten($tree), true)
            && ! in_array('2000', $flatten($tree), true))
        ->set('classFilter', 'expenses')
        ->assertSee(__('chart.no_match'));
});
