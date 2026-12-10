<?php

use App\Enums\RoleId;
use App\Livewire\ReportsHome;
use App\Models\User;
use App\Support\Navigation;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
});

function rhUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

it('shows every report the person may open in one page, in three parts', function () {
    Livewire::actingAs(rhUser(RoleId::Accountant, 'Ann'))->test(ReportsHome::class)
        ->assertSeeHtml('data-test="reports-financial"')
        ->assertSeeHtml('data-test="report-tb"')
        ->assertSeeHtml('data-test="reports-followup"');

    $this->actingAs(rhUser(RoleId::Cashier, 'Carl'))->get(route('reports'))->assertForbidden();
});

it('keeps the duplicated screens out of the menu, still open by their address', function () {
    $head = rhUser(RoleId::HeadOffice, 'Hana');
    $menu = collect(Navigation::visibleGroups($head))->flatten();

    // The side menu (2026-12-02): "All reports" is a link at the end of the reports, the opening balances are accounting.
    expect($menu)->not->toContain('approval')->not->toContain('log')->not->toContain('employees')->not->toContain('rcash')
        ->and($menu)->not->toContain('reports')->toContain('opening')->toContain('tb')
        ->and(Navigation::visibleGroups($head)['entries'])->toContain('opening')->toContain('chart');

    $this->actingAs($head)->get(route('reports'))->assertSeeHtml('data-test="menu-all-reports"');
});

it('lets the person search the reports and star their favourites, kept with the side menu', function () {
    Livewire::actingAs(rhUser(RoleId::Accountant, 'Ann'))->test(ReportsHome::class)
        ->assertSeeHtml('data-test="reports-search"')
        ->assertSeeHtml('data-test="reports-favourites"')
        ->assertSeeHtml('data-test="pin-tb"')
        ->assertSeeHtml('data-test="favourite-tb"')
        ->assertSeeHtml('hc.menu.favourites')
        ->assertSee(__('navigation.descriptions.tb'), false);
});
