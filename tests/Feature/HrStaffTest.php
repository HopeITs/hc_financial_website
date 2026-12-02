<?php

use App\Enums\RoleId;
use App\Livewire\PayrollScreen;
use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlProject;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Payroll\HrProjects;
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
    (require database_path('migrations/2026_12_08_090000_add_hr_places_and_project_links.php'))->up();
    (require database_path('migrations/2026_12_04_090000_add_programs_and_archive_to_agreements.php'))->up();
    (require database_path('migrations/2026_12_05_090000_add_tracking_link_to_contracts.php'))->up();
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
        $table->unsignedBigInteger('program_id')->nullable();
        $table->unsignedBigInteger('city_id')->nullable();
        $table->unsignedBigInteger('center_id')->nullable();
    });
    $schema->create('programs', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
    foreach (['cities', 'centers'] as $named) {
        $schema->create($named, function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ar');
        });
    }
    DB::connection('hr')->table('programs')->insert(['id' => 7, 'name' => 'Study Zone']);
    DB::connection('hr')->table('cities')->insert(['id' => 2, 'name_en' => 'Aleppo', 'name_ar' => 'حلب']);
    DB::connection('hr')->table('centers')->insert(['id' => 5, 'name_en' => 'Azizieh', 'name_ar' => 'العزيزية']);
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

/** @param array{program_id?: int, city_id?: int, center_id?: int|null} $place where the position is in HR */
function hrEmployee(int $id, string $en, string $ar, string $position, ?string $salary, array $contract = [], array $place = []): void
{
    [$firstEn, $lastEn] = explode(' ', $en);
    [$firstAr, $lastAr] = explode(' ', $ar);
    DB::connection('hr')->table('employees')->insert(['id' => $id, 'first_name_en' => $firstEn, 'last_name_en' => $lastEn, 'first_name_ar' => $firstAr, 'last_name_ar' => $lastAr]);
    $positionId = DB::connection('hr')->table('positions')->insertGetId(['title_en' => $position, 'title_ar' => $position] + $place);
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

/**
 * HC Tracking as the `tracking` connection reads it: agreement 10 (proposal 1) and 11 (proposal 2) both run Study
 * Zone (HR program 7) in Aleppo (HR city 2), the first only at the Azizieh center (5). Here, agreement 10 is on
 * project F2F and 11 on SZ, both projects in Aleppo.
 */
function hrTracking(): void
{
    config(['database.connections.tracking' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('tracking');
    $schema = Schema::connection('tracking');
    $schema->create('donor_proposal', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('proposal_id');
    });
    $schema->create('proposal_locations', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('proposal_id');
        $table->unsignedBigInteger('city_id');
        $table->unsignedBigInteger('program_id')->nullable();
    });
    $schema->create('proposal_location_centers', function (Blueprint $table) {
        $table->unsignedBigInteger('proposal_location_id');
        $table->unsignedBigInteger('center_id');
    });
    $tracking = DB::connection('tracking');
    $tracking->table('donor_proposal')->insert([['id' => 10, 'proposal_id' => 1], ['id' => 11, 'proposal_id' => 2]]);
    $tracking->table('proposal_locations')->insert([['id' => 100, 'proposal_id' => 1, 'city_id' => 2, 'program_id' => 7], ['id' => 200, 'proposal_id' => 2, 'city_id' => 2, 'program_id' => 7]]);
    $tracking->table('proposal_location_centers')->insert(['proposal_location_id' => 100, 'center_id' => 5]);

    GlProject::query()->whereIn('code', ['F2F', 'SZ'])->update(['city' => 'Aleppo']);
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas', 'name_ar' => 'كاريتاس', 'type' => 'church_agency', 'country' => 'Poland', 'currency' => 'EUR', 'is_active' => true]);
    foreach ([10 => 'F2F', 11 => 'SZ'] as $agreement => $project) {
        $contract = Contract::query()->create([
            'number' => 'CON-'.$agreement, 'donor_id' => $donor->id, 'title' => 'Study Zone '.$agreement, 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31',
            'currency' => 'EUR', 'amount' => '1000', 'fixed_rate' => '1.15', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => 1, 'tracking_agreement_id' => $agreement,
        ]);
        ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => $project, 'amount' => '1000']);
    }
}

it('puts an employee from HR on the project that HC Tracking gives their program, city and center', function () {
    hrTracking();
    // At the Azizieh center both agreements run: two projects to choose from. In another center only agreement 11.
    hrEmployee(5, 'Joseph Haddad', 'يوسف حداد', 'Teacher', ($this->encrypt)('1000'), [], ['program_id' => 7, 'city_id' => 2, 'center_id' => 5]);
    hrEmployee(6, 'Rana Khoury', 'رنا خوري', 'Teacher', ($this->encrypt)('600'), [], ['program_id' => 7, 'city_id' => 2, 'center_id' => 9]);

    app(HrStaff::class)->sync();

    $joseph = StaffMember::query()->where('hr_employee_id', 5)->firstOrFail();
    $rana = StaffMember::query()->where('hr_employee_id', 6)->firstOrFail();
    expect($rana->project_code)->toBe('SZ')
        ->and($rana->project_source)->toBe(StaffMember::SOURCE_TRACKING)
        ->and($joseph->project_code)->toBe('')
        ->and($joseph->project_options)->toBe(['F2F', 'SZ']);

    // Choosing one of the two keeps it chosen by hand.
    $manager = User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));
    Livewire::actingAs($manager)->withQueryParams(['tab' => 'staff'])->test(PayrollScreen::class)
        ->assertSeeHtml('data-test="choose-'.$joseph->id.'-F2F"')
        ->call('chooseProject', $joseph->id, 'F2F')
        ->assertSee(__('payroll.links.chosen', ['name' => $joseph->name, 'project' => 'F2F']));

    expect($joseph->refresh()->project_code)->toBe('F2F')
        ->and($joseph->project_source)->toBe(StaffMember::SOURCE_MANUAL);

    // HR moves Joseph to the other center: his project chosen by hand stays, marked for a look.
    DB::connection('hr')->table('positions')->where('id', DB::connection('hr')->table('contracts')->where('employee_id', 5)->value('position_id'))->update(['center_id' => 9]);
    Cache::flush();
    app()->forgetInstance(HrProjects::class);
    app(HrStaff::class)->sync();

    expect($joseph->refresh()->project_code)->toBe('F2F')
        ->and($joseph->project_review)->toBeTrue()
        ->and($joseph->project_options)->toBe(['SZ']);
});

it('puts every employee of an HR place linked by hand on its project, before HC Tracking', function () {
    hrTracking();
    hrEmployee(6, 'Rana Khoury', 'رنا خوري', 'Teacher', ($this->encrypt)('600'), [], ['program_id' => 7, 'city_id' => 2, 'center_id' => 9]);
    app(HrStaff::class)->sync();
    $manager = User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', RoleId::FinancialManager->name, RoleId::FinancialManager->value));

    Livewire::actingAs($manager)->withQueryParams(['tab' => 'staff'])->test(PayrollScreen::class)
        ->call('openLinks')
        ->assertSeeHtml('data-test="hr-links"')
        ->assertSee('Study Zone')
        ->assertSee('Aleppo')
        ->set('placeLinks.7|2|9', 'F2F')
        ->call('saveLink', '7|2|9')
        ->assertSee(trans_choice('payroll.links.saved', 1, ['count' => 1, 'project' => 'F2F']));

    $rana = StaffMember::query()->where('hr_employee_id', 6)->firstOrFail();
    expect($rana->project_code)->toBe('F2F')
        ->and($rana->project_source)->toBe(StaffMember::SOURCE_LINK);

    // The link holds at the next reading of HR too.
    app()->forgetInstance(HrProjects::class);
    app(HrStaff::class)->sync();
    expect($rana->refresh()->project_code)->toBe('F2F');
});
