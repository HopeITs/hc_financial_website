<?php

use App\Enums\RoleId;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    createFinanceSchema();
});

function nvUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

it('offers one New voucher button that lists only the kinds the person may record', function () {
    $this->actingAs(nvUser(RoleId::Accountant, 'Ann'));
    $accountant = Blade::render('<x-navigation.new-voucher />');

    expect($accountant)->toContain('data-test="new-voucher"')
        ->toContain('data-test="new-voucher-single"')
        ->toContain('data-test="new-voucher-receipt"')
        ->toContain('data-test="new-voucher-journal"')
        ->toContain(route('entries.payment'));

    $this->actingAs(nvUser(RoleId::Cashier, 'Carl'));
    $cashier = Blade::render('<x-navigation.new-voucher />');

    expect($cashier)->toContain('data-test="new-voucher-single"')->not->toContain('data-test="new-voucher-journal"');

    $this->actingAs(nvUser(RoleId::Employee, 'Eve'));

    expect(Blade::render('<x-navigation.new-voucher />'))->not->toContain('data-test="new-voucher"');
});
