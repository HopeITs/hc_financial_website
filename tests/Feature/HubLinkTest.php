<?php

use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlProject;
use App\Models\HrProjectLink;
use App\Models\StaffMember;
use App\Services\Contracts\TrackingAgreements;
use App\Services\Payroll\HrProjects;
use App\Services\Payroll\HrStaff;
use App\Support\DataLinks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The links with HR and Tracking read HC Hub once it is set up (finance request of 2026-12-03). The Hub's tables are
 * made here in a separate in-memory database, without a prefix, as the `hub` connection reads them: HR's employees,
 * contracts, positions and places, and Tracking's projects, members, proposals and agreements.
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

    // The old databases are not set up: everything comes from the Hub.
    config(['database.connections.hr.database' => '', 'database.connections.tracking.database' => '']);
    config(['database.connections.hub' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('hub');
    $schema = Schema::connection('hub');
    $schema->create('employees', function (Blueprint $table) {
        $table->id();
        $table->string('first_name_en');
        $table->string('last_name_en');
        $table->string('first_name_ar');
        $table->string('last_name_ar');
        $table->boolean('is_active')->default(true);
        $table->timestamp('archived_at')->nullable();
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
    $schema->create('projects', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedBigInteger('city_id');
        $table->unsignedBigInteger('program_id');
    });
    $schema->create('project_members', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->unsignedBigInteger('employee_id');
        $table->string('role', 30);
        $table->date('starts_on')->nullable();
        $table->date('ends_on')->nullable();
    });
    $schema->create('project_proposal', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->unsignedBigInteger('proposal_id');
    });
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

    $hub = DB::connection('hub');
    $hub->table('programs')->insert(['id' => 7, 'name' => 'Study Zone']);
    $hub->table('cities')->insert([['id' => 2, 'name_en' => 'Aleppo', 'name_ar' => 'حلب'], ['id' => 3, 'name_en' => 'Homs', 'name_ar' => 'حمص']]);
    $hub->table('centers')->insert(['id' => 5, 'name_en' => 'Azizieh', 'name_ar' => 'العزيزية']);
    // Hub projects 1 and 2 run Study Zone in Aleppo, for proposals 1 and 2; agreements 10 and 11 were signed for them.
    $hub->table('projects')->insert([['id' => 1, 'name' => 'Study Zone Aleppo A', 'city_id' => 2, 'program_id' => 7], ['id' => 2, 'name' => 'Study Zone Aleppo B', 'city_id' => 2, 'program_id' => 7]]);
    $hub->table('project_proposal')->insert([['project_id' => 1, 'proposal_id' => 1], ['project_id' => 2, 'proposal_id' => 2]]);
    $hub->table('donor_proposal')->insert([['id' => 10, 'proposal_id' => 1], ['id' => 11, 'proposal_id' => 2]]);
    // Both agreements run in Study Zone's Aleppo place, so the place alone cannot tell them apart.
    $hub->table('proposal_locations')->insert([['id' => 100, 'proposal_id' => 1, 'city_id' => 2, 'program_id' => 7], ['id' => 200, 'proposal_id' => 2, 'city_id' => 2, 'program_id' => 7]]);

    // Here, agreement 10 is on project F2F and 11 on SZ, both in Aleppo.
    GlProject::query()->whereIn('code', ['F2F', 'SZ'])->update(['city' => 'Aleppo']);
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas', 'name_ar' => 'كاريتاس', 'type' => 'church_agency', 'country' => 'Poland', 'currency' => 'EUR', 'is_active' => true]);
    foreach ([10 => 'F2F', 11 => 'SZ'] as $agreement => $project) {
        $contract = Contract::query()->create([
            'number' => 'CON-'.$agreement, 'donor_id' => $donor->id, 'title' => 'Study Zone '.$agreement, 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31',
            'currency' => 'EUR', 'amount' => '1000', 'fixed_rate' => '1.15', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => 1, 'tracking_agreement_id' => $agreement,
        ]);
        ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => $project, 'amount' => '1000']);
    }

    // The Hub encrypts salaries under the same key HR did.
    $key = Encrypter::generateKey('AES-256-CBC');
    config(['services.hr.salary_key' => 'base64:'.base64_encode($key)]);
    $this->encrypt = fn (string $amount): string => (new Encrypter($key, 'AES-256-CBC'))->encryptString($amount);
});

/** An employee of the Hub with a running contract, at Study Zone in Aleppo, at the Azizieh center. */
function hubEmployee(int $id, string $en, string $ar, ?string $salary, array $employee = []): void
{
    [$firstEn, $lastEn] = explode(' ', $en);
    [$firstAr, $lastAr] = explode(' ', $ar);
    $hub = DB::connection('hub');
    $hub->table('employees')->insert($employee + ['id' => $id, 'first_name_en' => $firstEn, 'last_name_en' => $lastEn, 'first_name_ar' => $firstAr, 'last_name_ar' => $lastAr]);
    $position = $hub->table('positions')->insertGetId(['title_en' => 'Teacher', 'title_ar' => 'مدرّس', 'program_id' => 7, 'city_id' => 2, 'center_id' => 5]);
    $hub->table('contracts')->insert([
        'employee_id' => $id, 'position_id' => $position, 'type' => 1, 'start_date' => now()->subMonths(3)->toDateString(),
        'end_date' => now()->addMonths(9)->toDateString(), 'salary' => $salary, 'currency' => 2, 'salary_per' => 1,
    ]);
}

it('reads HR and Tracking from the Hub once it is set up, and the old databases until then', function () {
    expect(DataLinks::usesHub())->toBeTrue()
        ->and(DataLinks::hr())->toBe('hub')
        ->and(DataLinks::tracking())->toBe('hub')
        ->and(app(HrStaff::class)->isAvailable())->toBeTrue()
        ->and(app(TrackingAgreements::class)->isAvailable())->toBeTrue();

    config(['database.connections.hub.database' => '']);

    expect(DataLinks::usesHub())->toBeFalse()
        ->and(DataLinks::hr())->toBe('hr')
        ->and(DataLinks::tracking())->toBe('tracking')
        ->and(app(HrStaff::class)->problem())->toContain('HR_DB_DATABASE is empty');
});

it('brings the Hub\'s employees onto the register with their salaries, and stops one the Hub archives', function () {
    hubEmployee(5, 'Joseph Haddad', 'يوسف حداد', ($this->encrypt)('1000'));
    hubEmployee(6, 'Rana Khoury', 'رنا خوري', ($this->encrypt)('600'));

    expect(app(HrStaff::class)->sync())->toMatchArray(['added' => 2]);
    $rana = StaffMember::query()->where('hr_employee_id', 6)->firstOrFail();
    expect($rana->name)->toBe('رنا خوري')
        ->and($rana->basic_pay)->toBe('600.00')
        ->and($rana->active)->toBeTrue();

    DB::connection('hub')->table('employees')->where('id', 6)->update(['archived_at' => now()]);
    app(HrStaff::class)->sync();

    expect($rana->refresh()->active)->toBeFalse();
});

it('puts an employee on the project they are a member of in the Hub, where their place alone offers two', function () {
    hubEmployee(5, 'Joseph Haddad', 'يوسف حداد', ($this->encrypt)('1000'));
    hubEmployee(6, 'Rana Khoury', 'رنا خوري', ($this->encrypt)('600'));
    // Joseph works on Hub project 2 (agreement 11, SZ); his membership of project 1 ended. Rana is a member of none.
    DB::connection('hub')->table('project_members')->insert([
        ['project_id' => 2, 'employee_id' => 5, 'role' => 'Member', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => null],
        ['project_id' => 1, 'employee_id' => 5, 'role' => 'Member', 'starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->subMonths(2)->toDateString()],
    ]);

    app(HrStaff::class)->sync();

    $joseph = StaffMember::query()->where('hr_employee_id', 5)->firstOrFail();
    $rana = StaffMember::query()->where('hr_employee_id', 6)->firstOrFail();
    expect($joseph->project_code)->toBe('SZ')
        ->and($joseph->project_source)->toBe(StaffMember::SOURCE_HUB)
        // Without a membership, the place gives both agreements' projects to choose from.
        ->and($rana->project_code)->toBe('')
        ->and($rana->project_options)->toBe(['F2F', 'SZ']);
});

it('keeps a place linked by hand before the Hub\'s memberships', function () {
    hubEmployee(5, 'Joseph Haddad', 'يوسف حداد', ($this->encrypt)('1000'));
    DB::connection('hub')->table('project_members')->insert(['project_id' => 2, 'employee_id' => 5, 'role' => 'Member', 'starts_on' => null, 'ends_on' => null]);
    HrProjectLink::query()->create(['hr_program_id' => 7, 'hr_city_id' => 2, 'hr_center_id' => null, 'project_code' => 'F2F']);

    app(HrStaff::class)->sync();

    expect(StaffMember::query()->where('hr_employee_id', 5)->value('project_code'))->toBe('F2F');

    // The link removed, the membership decides at the next reading.
    app(HrProjects::class)->link(7, 2, null, '', null);
    app()->forgetInstance(HrProjects::class);
    app(HrStaff::class)->sync();

    expect(StaffMember::query()->where('hr_employee_id', 5)->value('project_code'))->toBe('SZ');
});

it('tells IT how the links stand and what to fix', function () {
    hubEmployee(5, 'Joseph Haddad', 'يوسف حداد', ($this->encrypt)('1000'));

    $this->artisan('links:check')
        ->expectsOutputToContain('HC Hub')
        ->expectsOutputToContain('read (1 of 1 tried)')
        ->assertSuccessful();

    // A key that is not the one the salaries were encrypted with, and no agreement linked here.
    config(['services.hr.salary_key' => 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'))]);
    Contract::query()->update(['tracking_agreement_id' => null]);

    $this->artisan('links:check')
        ->expectsOutputToContain('the key opens none of 1 salaries')
        ->expectsOutputToContain('No agreement here is linked')
        ->assertFailed();
});

it('says on the staff register which program the employees come from, and when no agreement is linked', function () {
    Contract::query()->update(['tracking_agreement_id' => null]);
    $manager = \App\Models\User::query()->findOrFail(createFinanceUser('Fadi', 'secret pass', \App\Enums\RoleId::FinancialManager->name, \App\Enums\RoleId::FinancialManager->value));

    \Livewire\Livewire::actingAs($manager)->withQueryParams(['tab' => 'staff'])->test(\App\Livewire\PayrollScreen::class)
        ->assertSee(__('payroll.hr.linked', ['source' => 'HC Hub']))
        ->assertSeeHtml('data-test="hr-no-agreements"');
});
