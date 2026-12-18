<?php

use App\Enums\ContractClosingOutcome;
use App\Enums\ContractStatus;
use App\Enums\RoleId;
use App\Livewire\ContractPage;
use App\Livewire\Contracts;
use App\Livewire\Donors;
use App\Models\Contract;
use App\Models\ContractAudit;
use App\Models\ContractInstalment;
use App\Models\ContractProject;
use App\Models\ContractReceipt;
use App\Models\Donor;
use App\Models\GlCity;
use App\Models\GlProject;
use App\Models\User;
use App\Models\WebUserRole;
use App\Support\Navigation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    Carbon::setTestNow('2026-11-16 10:00:00');

    GlProject::query()->create(['code' => 'F2F', 'name' => 'Face to Face', 'restriction' => 'With donor restrictions', 'donor_currency' => 'USD', 'donor_rate' => 1, 'is_general_account' => false, 'legacy_account_id' => 10]);
    GlProject::query()->create(['code' => 'SZ', 'name' => 'Study Zone', 'restriction' => 'With donor restrictions', 'donor_currency' => 'USD', 'donor_rate' => 1, 'is_general_account' => false, 'legacy_account_id' => 20]);
});

function dcUser(RoleId $role, string $name): User
{
    $legacy = $role->isWebOnly() ? RoleId::Employee : $role;
    $id = createFinanceUser($name, 'secret pass', $legacy->name, $legacy->value);

    if ($role->isWebOnly()) {
        WebUserRole::create(['user_id' => $id, 'role_id' => $role]);
    }

    return User::query()->findOrFail($id);
}

function dcDonor(string $code = 'CARPL', string $currency = 'EUR'): Donor
{
    return Donor::query()->create([
        'code' => $code, 'name_en' => 'Caritas Poland', 'name_ar' => 'كاريتاس بولندا', 'type' => 'church_agency',
        'country' => 'Poland', 'currency' => $currency, 'is_active' => true,
    ]);
}

/**
 * An EUR 120,000 draft contract, optionally with its two project shares (80,000 / 40,000) and three instalments
 * (60,000 unconditional, then 36,000 and 24,000 conditional).
 */
function dcContract(bool $complete = true): Contract
{
    $contract = Contract::query()->create([
        'number' => 'CON-2026-001', 'donor_id' => dcDonor()->id, 'title' => 'Education support 2026',
        'starts_on' => '2026-03-01', 'ends_on' => '2027-02-28', 'currency' => 'EUR', 'amount' => '120000',
        'fixed_rate' => '1.15', 'restriction' => 'restricted', 'status' => 'draft', 'created_by' => 1,
    ]);

    if ($complete) {
        ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'F2F', 'amount' => '80000']);
        ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'SZ', 'amount' => '40000']);
        ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => 1, 'due_on' => '2026-03-01', 'amount' => '60000', 'is_conditional' => false]);
        ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => 2, 'due_on' => '2026-11-10', 'amount' => '36000', 'condition' => 'After the interim report is accepted', 'is_conditional' => true]);
        ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => 3, 'due_on' => '2027-03-31', 'amount' => '24000', 'condition' => 'After the final report is accepted', 'is_conditional' => true]);
    }

    return $contract;
}

// Donors

it('opens the donors screen in place of the placeholder and lists the donors', function () {
    dcDonor();

    $this->actingAs(dcUser(RoleId::Accountant, 'Ann'))->get('/funding/donors')
        ->assertOk()
        ->assertSee('Caritas Poland')
        ->assertSee('CARPL');
});

it('lets the financial manager add a donor with its contact', function () {
    Livewire::actingAs(dcUser(RoleId::FinancialManager, 'Fadi'))->test(Donors::class)
        ->call('add')
        ->set('nameEn', 'Mennonite Central Committee')
        ->set('nameAr', 'MCC')
        ->set('code', 'mcc')
        ->set('type', 'foundation')
        ->set('country', 'Canada')
        ->set('currency', 'USD')
        ->set('contactEmail', 'grants@example.org')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('Donor Mennonite Central Committee added.');

    $donor = Donor::query()->where('code', 'MCC')->firstOrFail();

    expect($donor->country)->toBe('Canada')
        ->and($donor->contact_email)->toBe('grants@example.org')
        ->and($donor->contact_phone)->toBeNull()
        ->and($donor->is_active)->toBeTrue();
});

it('refuses a second donor with the same code and a bad email', function () {
    dcDonor();

    Livewire::actingAs(dcUser(RoleId::FinancialManager, 'Fadi'))->test(Donors::class)
        ->call('add')
        ->set('nameEn', 'Other')->set('nameAr', 'آخر')->set('code', 'carpl')->set('type', 'foundation')
        ->set('contactEmail', 'not an email')
        ->call('save')
        ->assertHasErrors(['code' => 'unique', 'contactEmail' => 'email']);

    expect(Donor::query()->count())->toBe(1);
});

it('lets the accountant read the donors but not add or edit one', function () {
    $donor = dcDonor();

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(Donors::class)
        ->assertSee('Caritas Poland')
        ->assertDontSeeHtml('data-test="add-donor"')
        ->call('edit', $donor->id)
        ->assertForbidden();
});

it('keeps the cashier out of the donors screen', function () {
    $this->actingAs(dcUser(RoleId::Cashier, 'Cara'))->get('/funding/donors')->assertForbidden();
});

it('shows agreements in the funding menu of the financial manager but not of the cashier', function () {
    expect(__('navigation.screens.contracts'))->toBe('Agreements')
        ->and(__('navigation.groups.funding'))->toBe('Funding')
        ->and(Navigation::visibleGroups(dcUser(RoleId::FinancialManager, 'Fadi'))['funding'])->toBe(['donors', 'contracts'])
        ->and(collect(Navigation::visibleGroups(dcUser(RoleId::Cashier, 'Cara')))->flatten())->not->toContain('contracts');
});

// Contracts

it('registers a new contract as a draft and opens its page', function () {
    $donor = dcDonor();

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(Contracts::class)
        ->call('add')
        ->set('donorId', (string) $donor->id)
        ->assertSet('currency', 'EUR')
        ->set('title', 'Education support 2026')
        ->set('startsOn', '2026-03-01')
        ->set('endsOn', '2027-02-28')
        ->set('amount', '120000')
        ->set('fixedRate', '1.15')
        ->call('save')
        ->assertHasNoErrors();

    $contract = Contract::query()->firstOrFail();

    expect($contract->number)->toBe('CON-2026-001')
        ->and($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->isApproved())->toBeFalse()
        ->and($contract->currency)->toBe('EUR')
        ->and((string) $contract->fixed_rate)->toBe('1.150000');
});

it('numbers contracts per year of their start', function () {
    dcContract(complete: false);

    expect(Contract::nextNumber(2026))->toBe('CON-2026-002')
        ->and(Contract::nextNumber(2027))->toBe('CON-2027-001');
});

it('refuses approval until the project shares and the instalments add up to the contract', function () {
    $contract = dcContract(complete: false);
    ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'F2F', 'amount' => '80000']);

    Livewire::actingAs(dcUser(RoleId::FinancialManager, 'Fadi'))->test(ContractPage::class, ['contract' => $contract])
        ->call('approve')
        ->assertSee('The project shares add up to 80000.00, not to the agreement amount 120000.00.')
        ->assertSee('Add at least one instalment.');

    expect($contract->refresh()->isApproved())->toBeFalse();
});

it('lets the financial manager approve a complete contract, and then still take a project off it', function () {
    $contract = dcContract();
    $manager = dcUser(RoleId::FinancialManager, 'Fadi');

    // Projects and instalments can be deleted after approval too, by those who approve (finance request of 2026-12-02).
    Livewire::actingAs($manager)->test(ContractPage::class, ['contract' => $contract])
        ->call('approve')
        ->assertSee('Agreement approved.')
        ->set('tab', 'projects')
        ->call('removeShare', $contract->projects()->first()->id)
        ->assertSee(trans_choice('contracts.share_removed_with_lines', 0));

    $contract->refresh();

    expect($contract->isApproved())->toBeTrue()
        ->and($contract->approved_by)->toBe($manager->getKey())
        ->and($contract->status)->toBe(ContractStatus::Signed)
        ->and($contract->projects()->count())->toBe(1)
        ->and(ContractAudit::query()->where('contract_id', $contract->id)->where('action', ContractAudit::SHARE_REMOVED)->where('after_approval', true)->exists())->toBeTrue();
});

it('deletes an instalment and numbers the others again, but not one with a receipt, nor after approval for a preparer', function () {
    $contract = dcContract();
    $first = $contract->instalments()->orderBy('number')->first();
    ContractInstalment::query()->create(['contract_id' => $contract->id, 'number' => (int) $contract->instalments()->max('number') + 1, 'due_on' => '2027-01-01', 'amount' => '1', 'is_conditional' => false]);
    $count = $contract->instalments()->count();

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->set('tab', 'instalments')
        ->call('removeInstalment', $first->id)
        ->assertSee(__('contracts.instalment_removed'));

    expect($contract->instalments()->count())->toBe($count - 1)
        ->and($contract->instalments()->orderBy('number')->pluck('number')->all())->toBe(range(1, $count - 1))
        ->and(ContractAudit::query()->where('action', ContractAudit::INSTALMENT_REMOVED)->exists())->toBeTrue();

    $kept = $contract->instalments()->orderBy('number')->first();
    // The receipt's voucher itself does not matter here, only that the instalment has one.
    DB::statement('PRAGMA foreign_keys = OFF');
    ContractReceipt::query()->create(['contract_id' => $contract->id, 'instalment_id' => $kept->id, 'voucher_id' => 'CRV-2026-0001', 'amount' => '1', 'amount_usd' => '1', 'linked_by' => 1]);

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann2'))->test(ContractPage::class, ['contract' => $contract])
        ->call('removeInstalment', $kept->id)
        ->assertSee(__('contracts.instalment_remove_received', ['number' => $kept->number]));

    expect(ContractInstalment::query()->whereKey($kept->id)->exists())->toBeTrue();

    $contract->update(['approved_at' => now(), 'approved_by' => 1, 'status' => ContractStatus::Signed]);

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann3'))->test(ContractPage::class, ['contract' => $contract->refresh()])
        ->call('removeShare', $contract->projects()->first()->id)
        ->assertForbidden();
});

it('does not let the accountant approve a contract', function () {
    $contract = dcContract();

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->assertDontSeeHtml('data-test="approve-contract"')
        ->call('approve')
        ->assertForbidden();
});

it('adds a project share and an instalment while the contract is a draft', function () {
    $contract = dcContract(complete: false);

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->set('shareProject', 'SZ')->set('shareAmount', '40000')->call('addShare')
        ->assertHasNoErrors()
        ->set('shareProject', 'SZ')->set('shareAmount', '1')->call('addShare')
        ->assertHasErrors(['shareProject' => 'unique'])
        ->set('instalmentDue', '2026-06-01')->set('instalmentAmount', '50000')->set('instalmentConditional', true)->call('addInstalment')
        ->assertHasErrors(['instalmentCondition' => 'required'])
        ->set('instalmentCondition', 'After the interim report')->call('addInstalment')
        ->assertHasNoErrors();

    $instalment = $contract->instalments()->firstOrFail();

    expect($contract->projects()->pluck('project_code')->all())->toBe(['SZ'])
        ->and($instalment->number)->toBe(1)
        ->and($instalment->is_conditional)->toBeTrue()
        ->and($instalment->isRecognised())->toBeFalse();
});

it('creates a new project inside the agreement with the agreement donor, currency, rate and restriction', function () {
    $contract = dcContract(complete: false);
    GlCity::query()->create(['name' => 'Homs', 'is_active' => true]);

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->set('tab', 'projects')
        ->assertSeeHtml('data-test="new-project-form"')
        ->set('newProjectCode', ' edu-26 ')->set('newProjectName', 'Education Homs')->set('newProjectCity', 'Homs')->set('newProjectAmount', '70000')
        ->call('createProject')
        ->assertHasNoErrors()
        ->assertSee('Project created and added to the agreement.')
        ->set('newProjectCode', 'edu-26')->set('newProjectName', 'Again')->set('newProjectAmount', '1')
        ->call('createProject')
        ->assertHasErrors(['newProjectCode' => 'unique'])
        ->set('newProjectCode', 'bad code!')->set('newProjectCity', 'Nowhere')
        ->call('createProject')
        ->assertHasErrors(['newProjectCode' => 'regex', 'newProjectCity' => 'in']);

    $project = GlProject::query()->findOrFail('EDU-26');

    expect($project->name)->toBe('Education Homs')
        ->and($project->city)->toBe('Homs')
        ->and($project->donor)->toBe('Caritas Poland')
        ->and($project->restriction)->toBe('With donor restrictions')
        ->and($project->donor_currency)->toBe('EUR')
        ->and((string) $project->donor_rate)->toBe('1.150000')
        ->and($project->is_general_account)->toBeFalse()
        ->and($contract->projects()->pluck('amount', 'project_code')->map(fn ($amount) => (string) $amount)->all())->toBe(['EDU-26' => '70000.00']);
});

it('creates no project once the agreement is approved, and none for the general manager', function () {
    $contract = dcContract();

    Livewire::actingAs(dcUser(RoleId::GeneralManager, 'Gina'))->test(ContractPage::class, ['contract' => $contract])
        ->set('tab', 'projects')
        ->assertDontSeeHtml('data-test="new-project-form"')
        ->set('newProjectCode', 'GM')->set('newProjectName', 'Not theirs')->set('newProjectAmount', '10')
        ->call('createProject')
        ->assertForbidden();

    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->set('tab', 'projects')
        ->assertDontSeeHtml('data-test="new-project-form"')
        ->set('newProjectCode', 'LATE')->set('newProjectName', 'Late')->set('newProjectAmount', '10')
        ->call('createProject')
        ->assertSee('The agreement is approved: its project shares and instalments are fixed.');

    expect(GlProject::query()->whereIn('code', ['GM', 'LATE'])->count())->toBe(0);
});

it('counts a conditional instalment as income only once its condition is met', function () {
    $contract = dcContract();
    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);
    $second = $contract->instalments()->where('number', 2)->firstOrFail();

    $page = Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract]);

    expect($page->viewData('recognised'))->toBe('60000.00')
        ->and($page->viewData('lateCount'))->toBe(1)
        ->and($second->daysLate(Carbon::now()->toImmutable()))->toBe(6);

    $page->call('markConditionMet', $second->id);

    expect($second->refresh()->condition_met_on?->toDateString())->toBe('2026-11-16')
        ->and($page->viewData('recognised'))->toBe('96000.00')
        ->and($page->viewData('lateCount'))->toBe(0);
});

it('closes a contract with the donor approval, the financial manager first and the general manager after', function () {
    Storage::fake('local');
    $contract = dcContract();
    $contract->update(['approved_by' => 1, 'approved_at' => now(), 'status' => 'running']);
    $general = dcUser(RoleId::GeneralManager, 'Gina');

    Livewire::actingAs(dcUser(RoleId::Accountant, 'Ann'))->test(ContractPage::class, ['contract' => $contract])
        ->set('closingOutcome', ContractClosingOutcome::ReturnToDonor->value)
        ->set('closingNote', 'EUR 1,200 left, to return')
        ->call('requestClosing')
        ->assertHasErrors(['closingFile' => 'required'])
        ->set('closingFile', UploadedFile::fake()->create('donor-approval.pdf', 50, 'application/pdf'))
        ->call('requestClosing')
        ->assertHasNoErrors();

    $contract->refresh();
    expect($contract->isClosingRequested())->toBeTrue();
    Storage::disk('local')->assertExists((string) $contract->closing_file_path);

    Livewire::actingAs($general)->test(ContractPage::class, ['contract' => $contract])
        ->call('approveClosing')
        ->assertSee('This closing step is not yours');

    Livewire::actingAs(dcUser(RoleId::FinancialManager, 'Fadi'))->test(ContractPage::class, ['contract' => $contract])
        ->call('approveClosing')
        ->assertSee('Closing approved.');

    expect($contract->refresh()->status)->toBe(ContractStatus::Running);

    Livewire::actingAs($general)->test(ContractPage::class, ['contract' => $contract])
        ->call('approveClosing')
        ->assertSee('Closing approved.');

    expect($contract->refresh()->status)->toBe(ContractStatus::Ended)
        ->and($contract->isOpen())->toBeFalse();
});

it('shows a project manager only the contracts of their projects', function () {
    $contract = dcContract();
    $other = Contract::query()->create([
        'number' => 'CON-2026-002', 'donor_id' => $contract->donor_id, 'title' => 'Other', 'starts_on' => '2026-01-01',
        'ends_on' => '2026-12-31', 'currency' => 'USD', 'amount' => '1000', 'fixed_rate' => '1', 'restriction' => 'restricted',
        'status' => 'draft', 'created_by' => 1,
    ]);
    ContractProject::query()->create(['contract_id' => $other->id, 'project_code' => 'SZ', 'amount' => '1000']);

    // The scope takes the project codes the person may see (F2F and SZ share the first agreement, SZ the second).
    expect(Contract::query()->visibleTo(['F2F'])->pluck('number')->all())->toBe(['CON-2026-001'])
        ->and(Contract::query()->visibleTo(['SZ'])->orderBy('number')->pluck('number')->all())->toBe(['CON-2026-001', 'CON-2026-002'])
        ->and(Contract::query()->visibleTo(['NOPE'])->count())->toBe(0)
        ->and(Contract::query()->visibleTo(null)->count())->toBe(2);
});

it('downloads the signed contract and keeps the cashier out', function () {
    Storage::fake('local');
    $contract = dcContract();
    Storage::disk('local')->put('contract-files/'.$contract->id.'/signed.pdf', 'pdf');
    $contract->update(['signed_file_path' => 'contract-files/'.$contract->id.'/signed.pdf', 'signed_file_name' => 'contract.pdf']);

    $this->actingAs(dcUser(RoleId::Accountant, 'Ann'))
        ->get(route('funding.agreements.file', ['contract' => $contract->id, 'kind' => 'signed']))
        ->assertOk()
        ->assertDownload('contract.pdf');

    $this->actingAs(dcUser(RoleId::Cashier, 'Cara'))
        ->get(route('funding.agreements.file', ['contract' => $contract->id, 'kind' => 'signed']))
        ->assertForbidden();
});

it('keeps a logo for a donor, shows it, and takes it off', function () {
    Storage::fake('local');
    (require database_path('migrations/2026_11_28_100000_add_logo_to_gl_donors.php'))->up();
    $donor = dcDonor();
    $fadi = dcUser(RoleId::FinancialManager, 'Fadi');

    Livewire::actingAs($fadi)->test(Donors::class)
        ->call('edit', $donor->id)
        ->set('logo', UploadedFile::fake()->image('caritas.png', 120, 80))
        ->call('save')
        ->assertHasNoErrors();

    $path = $donor->fresh()->logo_path;
    expect($path)->toStartWith('donor-logos/')
        ->and(Storage::disk('local')->exists($path))->toBeTrue()
        ->and(Donor::named('Caritas Poland')?->id)->toBe($donor->id)
        ->and(Donor::named('كاريتاس بولندا')?->id)->toBe($donor->id);

    $this->actingAs($fadi)->get($donor->fresh()->logoUrl())->assertOk();

    // A file that is not an image is refused.
    Livewire::actingAs($fadi)->test(Donors::class)
        ->call('edit', $donor->id)
        ->set('logo', UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors('logo');

    Livewire::actingAs($fadi)->test(Donors::class)
        ->call('edit', $donor->id)
        ->set('removeLogo', true)
        ->call('save');

    expect($donor->fresh()->logo_path)->toBeNull()
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});

it('finds a project\'s donor through its agreement, or by a name that is close to the donor\'s', function () {
    $contract = dcContract();
    $other = Donor::query()->create(['code' => 'ACN', 'name_en' => 'Aid to the Church in Need', 'name_ar' => 'عون الكنيسة المتألمة', 'type' => 'church_agency', 'is_active' => true]);

    // F2F has no donor name, but its agreement is Caritas Poland's.
    expect(Donor::forProject(GlProject::query()->findOrFail('F2F'))?->id)->toBe($contract->donor_id);

    // A project with no agreement and a shorter name on it.
    $project = GlProject::query()->create(['code' => 'EDU', 'name' => 'Education', 'donor' => 'Caritas', 'restriction' => 'With donor restrictions', 'donor_currency' => 'USD', 'donor_rate' => 1, 'is_general_account' => false]);
    expect(Donor::forProject($project)?->id)->toBe($contract->donor_id)
        ->and(Donor::named('caritas poland')?->id)->toBe($contract->donor_id)
        ->and(Donor::named('ACN')?->id)->toBe($other->id)
        ->and(Donor::named('Unknown donor'))->toBeNull();

    // A fund's loan names its funder.
    expect(Donor::forProject(null, 'Aid to the Church in Need')?->id)->toBe($other->id);
});
