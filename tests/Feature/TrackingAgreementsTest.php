<?php

use App\Enums\RoleId;
use App\Livewire\TrackingImport;
use App\Livewire\TrackingLink;
use App\Models\Contract;
use App\Models\Donor;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Contracts\ContractException;
use App\Services\Contracts\TrackingAgreements;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
 * The link with HC Tracking's funding agreements (finance request of 2026-12-01). Tracking's tables are made here in
 * a separate in-memory database, as the `tracking` connection reads them.
 */

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_12_04_090000_add_programs_and_archive_to_agreements.php'))->up();
    (require database_path('migrations/2026_12_05_090000_add_tracking_link_to_contracts.php'))->up();

    config(['database.connections.tracking' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::purge('tracking');
    $schema = Schema::connection('tracking');
    $schema->create('donors', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });
    $schema->create('proposals', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('internal_project_number')->nullable();
        $table->string('status')->default('active');
        $table->date('planned_date_begin');
        $table->date('planned_date_end');
        $table->date('actual_date_begin')->nullable();
        $table->date('actual_date_end')->nullable();
        $table->date('extended_date_end')->nullable();
    });
    $schema->create('donor_proposal', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('donor_id');
        $table->unsignedBigInteger('proposal_id');
        $table->decimal('budget', 14, 2);
        $table->string('currency', 10);
        $table->string('external_project_number')->nullable();
    });
    $schema->create('funding_agreement_installments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('funding_agreement_id');
        $table->unsignedSmallInteger('sequence');
        $table->decimal('amount', 14, 2);
        $table->string('currency', 10);
        $table->date('scheduled_date');
    });
    $schema->create('transfers_tracking', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('donor_proposal_id');
        $table->decimal('payment_amount', 14, 2);
        $table->string('amount_transfered_currency', 10);
        $table->date('scheduled_date')->nullable();
        $table->date('transfer_date')->nullable();
        $table->date('arrival_date')->nullable();
        $table->decimal('amount_received', 14, 2)->nullable();
        $table->string('amount_received_currency', 10);
        $table->date('receive_date')->nullable();
        $table->string('ar_status')->default('pending');
    });

    $tracking = DB::connection('tracking');
    $tracking->table('donors')->insert(['id' => 1, 'name' => 'Caritas Poland']);
    $tracking->table('proposals')->insert(['id' => 1, 'name' => 'Education 2027', 'internal_project_number' => 'edu', 'planned_date_begin' => '2027-01-01', 'planned_date_end' => '2027-12-31']);
    $tracking->table('donor_proposal')->insert(['id' => 7, 'donor_id' => 1, 'proposal_id' => 1, 'budget' => 10000, 'currency' => 'EUR', 'external_project_number' => 'CP-55']);
    $tracking->table('funding_agreement_installments')->insert([
        ['funding_agreement_id' => 7, 'sequence' => 1, 'amount' => 6000, 'currency' => 'EUR', 'scheduled_date' => '2027-01-15'],
        ['funding_agreement_id' => 7, 'sequence' => 2, 'amount' => 4000, 'currency' => 'EUR', 'scheduled_date' => '2027-07-15'],
    ]);
    $tracking->table('transfers_tracking')->insert(['donor_proposal_id' => 7, 'payment_amount' => 6000, 'amount_transfered_currency' => 'EUR', 'scheduled_date' => '2027-01-15', 'transfer_date' => '2027-01-20', 'amount_received' => 5990, 'amount_received_currency' => 'EUR', 'ar_status' => 'received']);

    Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas Poland', 'name_ar' => 'كاريتاس بولندا', 'type' => 'church_agency', 'currency' => 'EUR', 'is_active' => true]);
    GlProject::query()->create(['code' => 'EDU', 'name' => 'Education', 'restriction' => 'With donor restrictions', 'donor_currency' => 'EUR', 'donor_rate' => 1.1, 'is_general_account' => false]);

    $id = createFinanceUser('Ann', 'secret pass', RoleId::Accountant->name, RoleId::Accountant->value);
    $this->ann = User::query()->findOrFail($id);
});

it('imports an agreement of Tracking as a draft with its instalments and its project, once', function () {
    $tracking = app(TrackingAgreements::class);
    $donor = (int) Donor::query()->value('id');

    expect($tracking->isAvailable())->toBeTrue()
        ->and($tracking->matchingDonor('caritas poland'))->toBe($donor)
        ->and(fn () => $tracking->import(7, $donor, '', false, $this->ann))->toThrow(ContractException::class);

    $contract = $tracking->import(7, $donor, '1.10', false, $this->ann);

    expect($contract->tracking_agreement_id)->toBe(7)
        ->and($contract->status->value)->toBe('draft')
        ->and($contract->title)->toBe('Education 2027')
        ->and($contract->donor_reference)->toBe('CP-55')
        ->and($contract->starts_on->toDateString())->toBe('2027-01-01')
        ->and($contract->instalments()->pluck('amount', 'number')->map(fn ($amount): string => (string) $amount)->all())->toBe([1 => '6000.00', 2 => '4000.00'])
        ->and($contract->projects()->sole()->project_code)->toBe('EDU')
        ->and($tracking->agreements()[0]['contract_number'])->toBe($contract->number)
        ->and(fn () => $tracking->import(7, $donor, '1.10', false, $this->ann))->toThrow(ContractException::class);
});

it('updates a draft from Tracking, and refuses once approved', function () {
    $tracking = app(TrackingAgreements::class);
    $contract = $tracking->import(7, (int) Donor::query()->value('id'), '1.10', false, $this->ann);

    DB::connection('tracking')->table('donor_proposal')->where('id', 7)->update(['budget' => 12000]);
    DB::connection('tracking')->table('funding_agreement_installments')->where('sequence', 2)->delete();
    DB::connection('tracking')->table('funding_agreement_installments')->where('sequence', 1)->update(['amount' => 12000]);

    expect($tracking->refresh($contract))->toBe([])
        ->and((string) $contract->refresh()->amount)->toBe('12000.00')
        ->and($contract->instalments()->pluck('amount', 'number')->map(fn ($amount): string => (string) $amount)->all())->toBe([1 => '12000.00']);

    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    expect(fn () => $tracking->refresh($contract->refresh()))->toThrow(ContractException::class);
});

it('lists Tracking\'s agreements on the agreements page and imports one, then shows its transfers on its page', function () {
    $page = Livewire::actingAs($this->ann)->test(TrackingImport::class)
        ->call('toggle')
        ->assertSeeHtml('data-test="tracking-row-7"')
        ->assertSet('donorFor.7', (string) Donor::query()->value('id'))
        ->call('import', 7)
        ->assertSee(__('tracking.rate_needed', ['currency' => 'EUR']))
        ->set('rateFor.7', '1.1')
        ->call('import', 7);

    $contract = Contract::query()->where('tracking_agreement_id', 7)->sole();
    $page->assertRedirect(route('funding.agreements.show', ['contract' => $contract->id]));

    Livewire::actingAs($this->ann)->test(TrackingLink::class, ['contractId' => $contract->id])
        ->assertSeeHtml('data-test="tracking-transfers"')
        ->assertSee('5,990.00')
        ->assertSeeHtml('data-test="tracking-refresh"');
});

it('says Tracking cannot be reached when the link is not set up', function () {
    config(['database.connections.tracking.database' => '']);

    expect(app(TrackingAgreements::class)->isAvailable())->toBeFalse();

    Livewire::actingAs($this->ann)->test(TrackingImport::class)
        ->call('toggle')
        ->assertSeeHtml('data-test="tracking-unavailable"');
});

it('links an agreement already entered here to its counterpart in Tracking, and undoes the link', function () {
    // Finance report of 2026-12-04: agreements entered by hand were linked to nothing.
    $contract = Contract::query()->create([
        'number' => 'CON-2027-001', 'donor_id' => (int) Donor::query()->value('id'), 'title' => 'Education 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31',
        'currency' => 'EUR', 'amount' => '10000', 'fixed_rate' => '1.10', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => $this->ann->getKey(),
    ]);

    Livewire::actingAs($this->ann)->test(TrackingImport::class)
        ->call('toggle')
        ->assertSeeHtml('data-test="tracking-attach-to-7"')
        ->call('link', 7)
        ->assertSee(__('tracking.choose_contract'))
        ->set('linkFor.7', (string) $contract->id)
        ->call('link', 7)
        ->assertSee(__('tracking.linked_done', ['number' => 'CON-2027-001']));

    // Linked, without anything of it changed; not imported a second time.
    expect($contract->refresh()->tracking_agreement_id)->toBe(7)
        ->and((string) $contract->amount)->toBe('10000.00')
        ->and(Contract::query()->count())->toBe(1);

    Livewire::actingAs($this->ann)->test(TrackingImport::class)
        ->call('toggle')
        ->assertSeeHtml('data-test="tracking-unlink-7"')
        ->call('unlink', $contract->id)
        ->assertSee(__('tracking.unlinked', ['number' => 'CON-2027-001']));

    expect($contract->refresh()->tracking_agreement_id)->toBeNull();
});
