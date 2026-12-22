<?php

use App\Enums\RoleId;
use App\Enums\VoucherType;
use App\Livewire\PayrollScreen;
use App\Livewire\Salaries;
use App\Models\GlBudgetLine;
use App\Models\Payroll;
use App\Models\PayrollSplit;
use App\Models\StaffMember;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Services\Excel\Datasets\PayrollLinesExcel;
use App\Services\Excel\Datasets\StaffExcel;
use App\Services\Excel\ExcelException;
use App\Services\Ledger\VoucherApprovals;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\Payrolls;
use App\Services\Search\GlobalSearch;
use App\Services\Signatures\Signatures;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('legacy');
    createLegacyHomeSchema();
    DB::connection('legacy')->table('tilltypes')->insert(['ID' => 2, 'Name' => 'USD']);

    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_add_contract_dates_to_gl_projects.php'))->up();
    (require database_path('migrations/2026_10_26_090000_create_gl_payroll_splits_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    seedChartWithTestProjects();

    foreach (['F2F', 'SZ'] as $code) {
        GlBudgetLine::query()->create(['key' => $code.'|Staff', 'project_code' => $code, 'name' => 'Staff', 'account_code' => '5101', 'budget' => 100000, 'currency' => 'USD']);
    }
});

function prUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

/** @param array<string, string> $shares budget line => percent */
function prSplit(int $employee, array $shares): void
{
    foreach ($shares as $key => $percent) {
        PayrollSplit::query()->create(['legacy_employee_id' => $employee, 'project_code' => explode('|', $key)[0], 'budget_line_key' => $key, 'percent' => $percent, 'valid_from' => '2026-01-01']);
    }
}

/** Joseph (#68, 1,000 USD, half on F2F and half on SZ) and Rana (#69, 600 USD, all on F2F), on F2F's payroll. */
function prStaff(): void
{
    $payrolls = app(Payrolls::class);
    $payrolls->saveStaff(null, ['employee_id' => '68', 'name' => 'Joseph', 'position' => 'Project Manager', 'project' => 'F2F', 'basic_pay' => '1000', 'currency' => 'USD']);
    $payrolls->saveStaff(null, ['employee_id' => '69', 'name' => 'Rana', 'position' => 'Teacher', 'project' => 'F2F', 'basic_pay' => '600', 'currency' => 'USD']);
    prSplit(68, ['F2F|Staff' => '50', 'SZ|Staff' => '50']);
    prSplit(69, ['F2F|Staff' => '100']);
}

it('makes the month\'s payroll: unpaid days, bonus, the Financial Manager\'s rate and approval, and one voucher on the budget lines', function () {
    prStaff();
    $ann = prUser(RoleId::Accountant, 'Ann');
    $fatima = prUser(RoleId::FinancialManager, 'Fatima');
    $payrolls = app(Payrolls::class);

    $payroll = $payrolls->open($ann, 'F2F', '2026-10', 'SYP');
    expect($payroll->lines()->count())->toBe(2);

    $payroll = $payrolls->setRate($payroll, '13000');
    $joseph = $payroll->lines()->where('employee_id', 68)->sole();
    $rana = $payroll->lines()->where('employee_id', 69)->sole();

    // 4.2 unpaid days of 1,000 USD is 140 USD, as on the payslip template.
    $payrolls->updateLine($payroll, $joseph, ['adjustment' => '0', 'unpaid_days' => '4.2', 'other_deductions' => '0', 'notes' => '']);
    $payrolls->updateLine($payroll, $rana, ['adjustment' => '50', 'unpaid_days' => '0', 'other_deductions' => '10', 'notes' => 'Bonus']);

    expect([$joseph->refresh()->unpaid_leave, $joseph->net, $joseph->net_paid])->toBe(['140.00', '860.00', '11180000.00'])
        ->and(array_column($joseph->allocations, 'amount'))->toBe(['5590000.00', '5590000.00'])
        ->and([$rana->refresh()->net, $rana->net_paid])->toBe(['640.00', '8320000.00'])
        ->and($payrolls->totals($payroll->refresh()->load('lines'))['paid'])->toBe('19500000.00');

    $payrolls->submit($payroll);
    expect($payrolls->mayApprove($ann, $payroll->refresh()))->toBeFalse();

    $payrolls->approve($fatima, $payroll);
    $voucher = $payrolls->pay($ann, $payroll->refresh(), '1112', '2026-10-30');

    $debits = VoucherLine::query()->where('voucher_id', $voucher->id)->where('debit_orig', '>', 0)->orderBy('budget_line_key')->get()
        ->map(fn (VoucherLine $line) => [$line->budget_line_key, $line->debit_orig])->all();

    expect($voucher->type)->toBe(VoucherType::Allocation)
        ->and($debits)->toBe([['F2F|Staff', '13910000.00'], ['SZ|Staff', '5590000.00']])
        ->and($payroll->refresh()->status)->toBe(Payroll::PAID);

    // A rejected payroll voucher puts the payroll back to approved.
    app(VoucherApprovals::class)->reject(Voucher::query()->findOrFail($voucher->id), $fatima, 'Wrong account');
    expect($payroll->refresh()->status)->toBe(Payroll::APPROVED)
        ->and($payroll->voucher_id)->toBeNull();
});

it('refuses a second payroll for the month, a missing split and a missing rate', function () {
    prStaff();
    $ann = prUser(RoleId::Accountant, 'Ann');
    $payrolls = app(Payrolls::class);
    $payrolls->saveStaff(null, ['employee_id' => '70', 'name' => 'Sami', 'project' => 'F2F', 'basic_pay' => '500', 'currency' => 'USD']);

    $payroll = $payrolls->open($ann, 'F2F', '2026-10', 'USD');

    expect(fn () => $payrolls->open($ann, 'F2F', '2026-10', 'USD'))->toThrow(PayrollException::class)
        ->and(fn () => $payrolls->submit($payroll))->toThrow(PayrollException::class, 'Sami');

    $payrolls->removeLine($payroll, $payroll->lines()->where('employee_id', 70)->sole());
    expect($payrolls->submit($payroll)->status)->toBe(Payroll::SUBMITTED);
});

it('shows the payroll and prints the summary and the payslips', function () {
    prStaff();
    $ann = prUser(RoleId::Accountant, 'Ann');
    $payroll = app(Payrolls::class)->open($ann, 'F2F', '2026-10', 'USD');

    Livewire::actingAs($ann)->withQueryParams(['payroll' => (string) $payroll->id])->test(PayrollScreen::class)
        ->assertSee('Joseph')->assertSee('Rana')
        ->assertSeeHtml('data-test="submit-payroll"');

    $this->actingAs($ann)->get(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'payslips']))
        ->assertOk()->assertSee('Payslip')->assertSee('Joseph')->assertSeeHtml('data-test="payslip-69"');
    $this->actingAs($ann)->get(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'summary']))
        ->assertOk()->assertSee('Payroll Summary');

    $this->actingAs(prUser(RoleId::Cashier, 'Carl'))->get(route('people.payroll'))->assertForbidden();
});

it('signs the payroll on its approval, and prints the signatures until it is sent back', function () {
    (require database_path('migrations/2026_12_18_090000_create_signature_tables.php'))->up();
    (require database_path('migrations/2026_12_22_090000_bind_signatures_to_their_papers.php'))->up();
    prStaff();
    $ann = prUser(RoleId::Accountant, 'Ann');
    $fatima = prUser(RoleId::FinancialManager, 'Fatima');
    $png = 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nsigned");
    $signatures = app(Signatures::class);
    $signatures->setUp($ann, $png, '1357', '1357');
    $signatures->setUp($fatima, $png, '2468', '2468');
    $payrolls = app(Payrolls::class);
    $payroll = $payrolls->open($ann, 'F2F', '2026-10', 'USD');

    // A payroll still being prepared has nothing to sign.
    expect($signatures->unsignedBoxes($ann, 'payroll', (string) $payroll->id))->toBe([]);
    $payrolls->submit($payroll);

    Livewire::actingAs($ann)->withQueryParams(['payroll' => (string) $payroll->id])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="sign-paper"')
        ->set('signPin', '1357')->call('signPaper')
        ->assertSet('problems', [])
        ->assertSeeHtml('data-test="signed-prepared"');

    Livewire::actingAs($fatima)->withQueryParams(['payroll' => (string) $payroll->id])->test(PayrollScreen::class)
        ->set('signPin', '0000')->call('approve')
        ->assertSet('problems', [__('signatures.problem.wrong_pin')])
        ->set('signPin', '2468')->call('approve')
        ->assertSet('problems', []);

    expect($payroll->refresh()->status)->toBe(Payroll::APPROVED)
        ->and(array_keys($signatures->forDocument('payroll', (string) $payroll->id)))->toBe(['prepared', 'approved_4']);

    $this->actingAs($ann)->get(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'summary']))
        ->assertOk()->assertSeeHtml('data-test="print-signed-prepared"')->assertSeeHtml('data-test="print-signed-approved_4"');
    $this->actingAs($ann)->get(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'payslips']))
        ->assertOk()->assertSeeHtml('data-test="print-signed-prepared"');

    $payroll->update(['status' => Payroll::DRAFT, 'approvals' => []]);
    expect($signatures->forDocument('payroll', (string) $payroll->id))->toBe([]);
});

it('prints one employee\'s payslip on its own, from that employee\'s row', function () {
    prStaff();
    $ann = prUser(RoleId::Accountant, 'Ann');
    $payroll = app(Payrolls::class)->open($ann, 'F2F', '2026-10', 'USD');
    $one = route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'payslips', 'employee' => 69]);

    Livewire::actingAs($ann)->withQueryParams(['payroll' => (string) $payroll->id])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="payslip-print-69"')
        ->assertSeeHtml(e($one));

    $this->actingAs($ann)->get($one)
        ->assertOk()->assertSeeHtml('data-test="payslip-69"')->assertDontSeeHtml('data-test="payslip-68"');
    // Someone not on this payroll has no payslip in it.
    $this->actingAs($ann)->get(route('people.payroll.print', ['payroll' => $payroll->id, 'form' => 'payslips', 'employee' => 999]))->assertNotFound();
});

it('adds staff from Excel and takes a month\'s absences, bonuses and deductions from Excel', function () {
    $ann = prUser(RoleId::Accountant, 'Ann');
    $staff = app(StaffExcel::class);

    $read = [
        ['row' => 2, 'cells' => ['68', 'Joseph', 'Project Manager', 'F2F', '1000', 'usd', '1']],
        ['row' => 3, 'cells' => ['69', 'Rana', 'Teacher', 'F2F', '600', 'USD', '']],
    ];
    expect($staff->save($read, $ann, []))->toBe(2)
        ->and(StaffMember::query()->where('employee_id', 68)->value('currency'))->toBe('USD');

    // A wrong row stops the whole file.
    expect(fn () => $staff->save([['row' => 2, 'cells' => ['70', '', '', 'NOPE', '0', 'EUR', 'maybe']]], $ann, []))->toThrow(ExcelException::class);

    prSplit(68, ['F2F|Staff' => '100']);
    prSplit(69, ['F2F|Staff' => '100']);
    $payroll = app(Payrolls::class)->open($ann, 'F2F', '2026-10', 'USD');

    app(PayrollLinesExcel::class)->save([
        ['row' => 2, 'cells' => ['68', 'Joseph', '0', '4.2', '0', '']],
        ['row' => 3, 'cells' => ['69', 'Rana', '50', '', '10', 'Bonus']],
    ], $ann, ['payroll' => $payroll->id]);

    expect($payroll->lines()->where('employee_id', 68)->value('net'))->toBe('860.00')
        ->and($payroll->lines()->where('employee_id', 69)->value('net'))->toBe('640.00');

    expect(fn () => app(PayrollLinesExcel::class)->save([['row' => 2, 'cells' => ['99', 'Nobody', '0', '0', '0', '']]], $ann, ['payroll' => $payroll->id]))
        ->toThrow(ExcelException::class);
});

it('finds an employee from the search', function () {
    prStaff();

    $found = app(GlobalSearch::class)->search(prUser(RoleId::Accountant, 'Ann'), 'Joseph');

    expect(collect($found['staff'] ?? [])->pluck('label')->all())->toBe(['Joseph · #68'])
        ->and(app(GlobalSearch::class)->search(prUser(RoleId::Cashier, 'Carl'), 'Joseph'))->not->toHaveKey('staff');
});

it('searches, filters, sorts and groups the staff list', function () {
    prStaff();
    app(Payrolls::class)->saveStaff(null, ['employee_id' => '70', 'name' => 'Sami', 'position' => 'Teacher', 'project' => 'SZ', 'basic_pay' => '400', 'currency' => 'USD', 'active' => '0']);
    $names = fn ($members): array => $members->pluck('name')->all();

    Livewire::actingAs(prUser(RoleId::FinancialManager, 'Fadi'))->withQueryParams(['tab' => 'staff'])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="staff-tools"')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Joseph', 'Rana', 'Sami'])
        ->set('staffSearch', 'teach')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Rana', 'Sami'])
        ->set('staffState', 'active')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Rana'])
        ->call('clearStaffFilters')
        ->call('sortStaff', 'basic_pay')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Sami', 'Rana', 'Joseph'])
        ->call('sortStaff', 'basic_pay')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Joseph', 'Rana', 'Sami'])
        ->set('staffProject', 'SZ')
        ->assertViewHas('members', fn ($members): bool => $names($members) === ['Sami'])
        ->set('staffProject', '')
        ->set('staffGroup', 'project')
        ->assertSeeHtml('data-test="staff-group-row"')
        // Each group counts its people and adds up the pay of the active ones, per currency.
        ->assertViewHas('staffGroups', fn (array $groups): bool => array_column($groups, 'label') === ['F2F', 'SZ']
            && $groups[0]['pay'] === ['USD' => '1600.00'] && $groups[1]['pay'] === []);
});

it('sets the salary split on the payroll\'s own tab, choosing the employee from the staff register', function () {
    prStaff();

    Livewire::actingAs(prUser(RoleId::FinancialManager, 'Fadi'))->withQueryParams(['tab' => 'splits'])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="tab-splits"')
        ->assertSet('tab', 'splits')
        ->assertDontSeeHtml('data-test="payrolls-table"');

    $split = Livewire::actingAs(prUser(RoleId::Accountant, 'Ann'))->test(Salaries::class, ['embedded' => true])
        ->assertSeeHtml('data-test="split-employee"')
        ->assertSee('Joseph')
        ->set('employeeId', '68')
        ->assertSet('employeeName', 'Joseph');

    expect($split->get('splitRows'))->toHaveCount(2);
});
