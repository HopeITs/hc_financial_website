<?php

use App\Enums\RoleId;
use App\Livewire\PayrollScreen;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Payroll\HrStaff;
use App\Services\Payroll\Payrolls;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
 * The staff register kept in step with HC HR (finance request of 2026-12-02). HR's tables are made here in a separate
 * in-memory database, as the `hr` connection reads them; its salaries are encrypted under a key of HR's own.
 */

beforeEach(function () {
    createFinanceSchema();
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('legacy');
    createLegacyHomeSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_add_contract_dates_to_gl_projects.php'))->up();
    (require database_path('migrations/2026_10_26_090000_create_gl_payroll_splits_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    (require database_path('migrations/2026_12_07_090000_add_hr_link_to_staff.php'))->up();
    seedChartWithTestProjects();
    Cache::flush();

    // HR's tables carry the server's prefix (hchr_employees, ...), as on the server.
    config(['database.connections.hr' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'hchr_', 'foreign_key_constraints' => false]]);
    DB::purge('hr');
    $schema = Schema::connection('hr');
    $schema->create('employees', function (Blueprint $table) {
        $table->id();
        $table->string('first_name_en');
        $table->string('last_name_en');
        $table->string('first_name_ar');
        $table->string('last_name_ar');
        $table->boolean('is_active')->default(true);
        $table->string('record_status', 16)->default('complete');
    });
    $schema->create('positions', function (Blueprint $table) {
        $table->id();
        $table->string('title_en');
        $table->string('title_ar');
    });
    $schema->create('contracts', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('employee_id');
        $table->unsignedBigInteger('position_id')->nullable();
        $table->unsignedTinyInteger('type')->nullable();
        $table->date('start_date')->nullable();
        $table->date('end_date')->nullable();
        $table->date('terminated_at')->nullable();
        $table->boolean('is_active')->default(true);
        $table->text('salary')->nullable();
        $table->unsignedTinyInteger('currency')->default(2);
        $table->unsignedTinyInteger('salary_per')->default(1);
    });

    $key = Encrypter::generateKey('AES-256-CBC');
    config(['services.hr.salary_key' => 'base64:'.base64_encode($key)]);
    $this->encrypt = fn (string $amount): string => (new Encrypter($key, 'AES-256-CBC'))->encryptString($amount);
});

function hrEmployee(int $id, string $en, string $ar, string $position, ?string $salary, array $contract = []): void
{
    [$firstEn, $lastEn] = explode(' ', $en);
    [$firstAr, $lastAr] = explode(' ', $ar);
    DB::connection('hr')->table('employees')->insert(['id' => $id, 'first_name_en' => $firstEn, 'last_name_en' => $lastEn, 'first_name_ar' => $firstAr, 'last_name_ar' => $lastAr]);
    $positionId = DB::connection('hr')->table('positions')->insertGetId(['title_en' => $position, 'title_ar' => $position]);
    DB::connection('hr')->table('contracts')->insert($contract + [
        'employee_id' => $id, 'position_id' => $positionId, 'type' => 1, 'start_date' => now()->subMonths(3)->toDateString(),
        'end_date' => now()->addMonths(9)->toDateString(), 'salary' => $salary, 'currency' => 2, 'salary_per' => 1,
    ]);
}

it('brings HR\'s employees onto the register, links one entered before by name, and keeps the project chosen here', function () {
    app(Payrolls::class)->saveStaff(null, ['employee_id' => '68', 'name' => 'يوسف حداد', 'position' => 'Old title', 'project' => 'F2F', 'basic_pay' => '900', 'currency' => 'USD']);
    hrEmployee(5, 'Joseph Haddad', 'يوسف حداد', 'Project Manager', ($this->encrypt)('1000'));
    hrEmployee(6, 'Rana Khoury', 'رنا خوري', 'Teacher', ($this->encrypt)('600'));
    // A draft contract in HR is not a contract yet.
    hrEmployee(7, 'Sami Nasr', 'سامي نصر', 'Driver', ($this->encrypt)('400'), ['type' => 4]);

    $result = app(HrStaff::class)->sync();

    expect($result)->toMatchArray(['added' => 1, 'linked' => 1, 'no_project' => 1]);

    $joseph = StaffMember::query()->where('employee_id', 68)->firstOrFail();
    expect($joseph->hr_employee_id)->toBe(5)
        ->and($joseph->position)->toBe('Project Manager')
        ->and($joseph->basic_pay)->toBe('1000.00')
        ->and($joseph->project_code)->toBe('F2F')
        ->and($joseph->active)->toBeTrue();

    $rana = StaffMember::query()->where('hr_employee_id', 6)->firstOrFail();
    expect($rana->name)->toBe('رنا خوري')
        ->and($rana->project_code)->toBe('')
        ->and($rana->employee_id)->toBeGreaterThanOrEqual(900000)
        ->and(StaffMember::query()->where('hr_employee_id', 7)->exists())->toBeFalse();

    // A change in HR comes in at the next reading; an ended contract stops the employee, who stays on the register.
    DB::connection('hr')->table('contracts')->where('employee_id', 5)->update(['salary' => ($this->encrypt)('1200')]);
    DB::connection('hr')->table('contracts')->where('employee_id', 6)->update(['end_date' => now()->subDay()->toDateString()]);

    expect(app(HrStaff::class)->sync())->toMatchArray(['updated' => 2, 'added' => 0]);
    expect($joseph->refresh()->basic_pay)->toBe('1200.00')
        ->and($rana->refresh()->active)->toBeFalse();
});

it('keeps the salary entered here when HR\'s salaries cannot be read', function () {
    config(['services.hr.salary_key' => null]);
    app(Payrolls::class)->saveStaff(null, ['employee_id' => '68', 'name' => 'Joseph Haddad', 'project' => 'F2F', 'basic_pay' => '900', 'currency' => 'USD']);
    hrEmployee(5, 'Joseph Haddad', 'يوسف حداد', 'Project Manager', ($this->encrypt)('1000'));

    $hr = app(HrStaff::class);
    expect($hr->readsSalaries())->toBeFalse()
        ->and($hr->sync())->toMatchArray(['linked' => 1, 'salary_kept' => 1]);
    expect(StaffMember::query()->where('employee_id', 68)->value('basic_pay'))->toBe('900.00');
});

it('lets only the project and the pay of an employee from HR change here', function () {
    hrEmployee(5, 'Joseph Haddad', 'يوسف حداد', 'Project Manager', ($this->encrypt)('1000'));
    app(HrStaff::class)->sync();
    $member = StaffMember::query()->where('hr_employee_id', 5)->firstOrFail();
    $manager = User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));

    Livewire::actingAs($manager)->withQueryParams(['tab' => 'staff'])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="hr-link"')
        ->assertSeeHtml('data-test="no-project-'.$member->id.'"')
        ->call('editStaff', $member->id)
        ->assertSeeHtml('data-test="s-from-hr"')
        ->set('staff.name', 'Someone else')
        ->set('staff.project', 'F2F')
        ->call('saveStaff')
        ->assertSet('staffEditing', '')
        ->call('syncHr')
        ->assertSee(__('payroll.hr.synced', ['added' => 0, 'updated' => 0, 'linked' => 0, 'stopped' => 0, 'no_project' => 0, 'salary_kept' => 0]));

    expect($member->refresh()->name)->toBe('يوسف حداد')
        ->and($member->project_code)->toBe('F2F');
});

it('stays off while HR is not set up', function () {
    config(['database.connections.hr.database' => '']);

    expect(app(HrStaff::class)->isAvailable())->toBeFalse()
        ->and(app(HrStaff::class)->sync())->toBeNull()
        ->and(app(HrStaff::class)->problem())->toContain('HR_DB_DATABASE is empty');
});

it('tells IT which of HR\'s tables or columns it cannot read', function () {
    Schema::connection('hr')->drop('positions');

    expect(app(HrStaff::class)->problem())->toContain('"hchr_positions" cannot be read');
    $this->artisan('hr:sync-staff')->assertFailed();

    // The register shows the same reason, to pass on to IT.
    $manager = User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));
    Livewire::actingAs($manager)->withQueryParams(['tab' => 'staff'])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="hr-problem"')
        ->assertSee('cannot be read');
});
