<?php

use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Livewire\BudgetVersionsPanel;
use App\Livewire\Vouchers;
use App\Models\BudgetVersion;
use App\Models\Contract;
use App\Models\ContractProject;
use App\Models\Donor;
use App\Models\GlBudgetLine;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherBudgetDecision;
use App\Services\Budget\BudgetControl;
use App\Services\Budget\BudgetDecisionException;
use App\Services\Budget\BudgetVersions;
use App\Services\Ledger\LedgerRuleException;
use App\Services\Ledger\LineDraft;
use App\Services\Ledger\PostVoucher;
use App\Services\Ledger\VoucherApprovals;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();

    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('legacy');
    createLegacyHomeSchema();
    DB::connection('legacy')->table('tilltypes')->insert(['ID' => 2, 'Name' => 'USD']);

    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_12_16_090000_create_budget_control_tables.php'))->up();
    seedChartWithTestProjects();

    // A 500 USD budget line on F2F, so the figures are plain.
    GlBudgetLine::query()->create(['key' => 'F2F|Rent', 'project_code' => 'F2F', 'donor' => 'Caritas Poland', 'name' => 'Rent', 'account_code' => '5501', 'budget' => 500, 'currency' => 'USD']);
});

function bcUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

/** A pending payment of $amount USD on 5501 for $project, from the Aleppo USD safe, on a budget line or none. */
function bcPayment(int $by, int $amount, ?string $budgetLine = 'F2F|Rent', string $project = 'F2F'): Voucher
{
    return app(PostVoucher::class)->post(ledgerReceipt(['type' => VoucherType::Payment, 'preparedBy' => $by, 'date' => CarbonImmutable::parse('2026-03-10'), 'description' => 'Payment'], [
        new LineDraft('5501', 'USD', debit: $amount, projectCode: $project, budgetLineKey: $budgetLine),
        new LineDraft('1111', 'USD', credit: $amount, projectCode: $project, fundSource: FundSource::DonorGrant),
    ]));
}

it('approves a payment that stays within its budget line, with no decision needed', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $voucher = bcPayment((int) $accountant->getKey(), 300);

    expect(app(BudgetControl::class)->exceptions($voucher))->toBe([]);

    $approved = app(VoucherApprovals::class)->approve($voucher, bcUser(RoleId::FinancialManager, 'fadi'));

    expect($approved->status)->toBe(VoucherStatus::Approved);
});

it('holds a payment that goes over its budget line until the financial manager approves the overrun with a reason', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $manager = bcUser(RoleId::FinancialManager, 'fadi');
    app(VoucherApprovals::class)->approve(bcPayment((int) $accountant->getKey(), 400), $manager);
    $voucher = bcPayment((int) $accountant->getKey(), 200);

    $exceptions = app(BudgetControl::class)->exceptions($voucher);
    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['kind'])->toBe('overrun')
        ->and($exceptions[0]['spent'])->toBe('400.00')
        ->and($exceptions[0]['amount'])->toBe('200.00')
        ->and($exceptions[0]['budget'])->toBe('500.00');

    expect(fn () => app(VoucherApprovals::class)->approve($voucher, $manager))->toThrow(LedgerRuleException::class);

    expect(fn () => app(BudgetControl::class)->decide($voucher, $manager, '  '))->toThrow(BudgetDecisionException::class)
        ->and(fn () => app(BudgetControl::class)->decide($voucher, $accountant, 'Rent went up'))->toThrow(BudgetDecisionException::class);

    app(BudgetControl::class)->decide($voucher, $manager, 'Rent went up in March');

    $decision = VoucherBudgetDecision::query()->where('voucher_id', $voucher->id)->sole();
    expect($decision->kind)->toBe('overrun')
        ->and($decision->decision)->toBe('keep')
        ->and($decision->reason)->toBe('Rent went up in March')
        ->and($decision->decided_by)->toBe((int) $manager->getKey())
        ->and(app(VoucherApprovals::class)->approve($voucher, $manager)->status)->toBe(VoucherStatus::Approved);
});

it('holds a spend on an agreement project with no budget line, and keeps it on the agreement when decided so', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $manager = bcUser(RoleId::FinancialManager, 'fadi');
    $voucher = bcPayment((int) $accountant->getKey(), 120, budgetLine: null);

    $exceptions = app(BudgetControl::class)->undecided($voucher);
    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0]['kind'])->toBe('outside')
        ->and($exceptions[0]['project_code'])->toBe('F2F')
        ->and($exceptions[0]['account_code'])->toBe('5501')
        ->and($exceptions[0]['amount'])->toBe('120.00');

    app(BudgetControl::class)->decide($voucher, $manager, 'Urgent repair, donor to be asked', [$exceptions[0]['match'] => 'keep']);

    expect($voucher->lines()->pluck('project_code')->unique()->all())->toBe(['F2F'])
        ->and(app(VoucherApprovals::class)->approve($voucher, $manager)->status)->toBe(VoucherStatus::Approved);
});

it('moves a spend outside the budget to CHC own funds when the financial manager decides so', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $manager = bcUser(RoleId::FinancialManager, 'fadi');
    $voucher = bcPayment((int) $accountant->getKey(), 120, budgetLine: null);
    $match = app(BudgetControl::class)->undecided($voucher)[0]['match'];

    app(BudgetControl::class)->decide($voucher, $manager, 'Not a donor cost', [$match => 'core']);

    $lines = $voucher->lines()->orderBy('line_no')->get();
    expect($lines->pluck('project_code')->unique()->values()->all())->toBe(['CORE'])
        ->and($lines->firstWhere('account_code', '1111')->fund_source)->toBe(FundSource::ChcOwnFunds)
        ->and(VoucherBudgetDecision::query()->where('voucher_id', $voucher->id)->value('decision'))->toBe('core')
        ->and(app(BudgetControl::class)->undecided($voucher->refresh()))->toBe([])
        ->and(app(VoucherApprovals::class)->approve($voucher, $manager)->status)->toBe(VoucherStatus::Approved);
});

it('never treats CHC own funds or a project without budget lines as outside the budget', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');

    expect(app(BudgetControl::class)->exceptions(bcPayment((int) $accountant->getKey(), 50, budgetLine: null, project: 'CORE')))->toBe([])
        ->and(app(BudgetControl::class)->exceptions(bcPayment((int) $accountant->getKey(), 50, budgetLine: null, project: 'GEN-ALP-USD')))->toBe([]);
});

it('shows the budget exception on the voucher and lets the financial manager decide it there', function () {
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $manager = bcUser(RoleId::FinancialManager, 'fadi');
    $voucher = bcPayment((int) $accountant->getKey(), 120, budgetLine: null);

    Livewire::actingAs($accountant)->test(Vouchers::class, ['number' => $voucher->id])
        ->assertSeeHtml('data-test="budget-control"')
        ->assertSeeHtml('data-test="budget-waiting"')
        ->assertDontSeeHtml('data-test="budget-decide-form"');

    Livewire::actingAs($manager)->test(Vouchers::class)
        ->set('number', $voucher->id)
        ->assertSeeHtml('data-test="budget-decide-form"')
        ->call('approve')
        ->assertSee(__('budget.needs_decision_outside', ['project' => 'F2F', 'account' => '5501']))
        ->set('budgetReason', 'Urgent repair')
        ->call('decideBudget')
        ->assertSee(__('budget.decided_notice'))
        ->assertSeeHtml('data-test="budget-decisions"')
        ->call('approve')
        ->assertSee(__('vouchers.approved_notice', ['number' => $voucher->id]));

    expect($voucher->refresh()->status)->toBe(VoucherStatus::Approved);
});

// Budget versions

/** An approved USD agreement on F2F, so the budget line "F2F|Rent" is its budget. */
function bcAgreement(): Contract
{
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas Poland', 'name_ar' => 'كاريتاس بولندا', 'type' => 'church_agency', 'currency' => 'USD', 'is_active' => true]);
    $contract = Contract::query()->create([
        'number' => 'CON-2026-001', 'donor_id' => $donor->id, 'title' => 'Education 2026', 'starts_on' => '2026-01-01',
        'ends_on' => '2026-12-31', 'currency' => 'USD', 'amount' => '1500', 'fixed_rate' => '1', 'restriction' => 'restricted',
        'status' => 'running', 'created_by' => 1, 'approved_by' => 1, 'approved_at' => now(),
    ]);
    ContractProject::query()->create(['contract_id' => $contract->id, 'project_code' => 'F2F', 'amount' => '1500']);

    return $contract;
}

it('saves the original budget, then a revision only with a reason and the donor approval, each approved by the financial manager', function () {
    Storage::fake('local');
    $contract = bcAgreement();
    $accountant = bcUser(RoleId::Accountant, 'ann');
    $manager = bcUser(RoleId::FinancialManager, 'fadi');
    $versions = app(BudgetVersions::class);

    $original = $versions->save($contract, $accountant);
    expect($original->number)->toBe(1)
        ->and($original->lines()->count())->toBe(GlBudgetLine::query()->where('project_code', 'F2F')->count())
        ->and(fn () => $versions->save($contract, $accountant))->toThrow(BudgetDecisionException::class)
        ->and(fn () => $versions->approve($original, $accountant))->toThrow(BudgetDecisionException::class);

    $versions->approve($original, $manager);
    expect($original->refresh()->isApproved())->toBeTrue()
        ->and($versions->differsFromLatest($contract))->toBeFalse();

    GlBudgetLine::query()->whereKey('F2F|Rent')->update(['budget' => 700]);
    expect($versions->differsFromLatest($contract))->toBeTrue()
        ->and(fn () => $versions->save($contract, $accountant, 'Rent went up'))->toThrow(BudgetDecisionException::class);

    $revision = $versions->save($contract, $accountant, 'Rent went up', UploadedFile::fake()->create('donor-ok.pdf', 20, 'application/pdf'));
    $versions->approve($revision, $manager);

    $compare = $versions->compare($contract);
    expect($revision->number)->toBe(2)
        ->and($compare['original']['F2F|Rent'])->toBe('500.00')
        ->and($compare['approved']['F2F|Rent'])->toBe('700.00')
        ->and($compare['approved_number'])->toBe(2);
    Storage::disk('local')->assertExists((string) $revision->approval_file_path);
});

it('shows the budget versions on the agreement and saves the original from there', function () {
    $contract = bcAgreement();

    Livewire::actingAs(bcUser(RoleId::Accountant, 'ann'))->test(BudgetVersionsPanel::class, ['contractId' => $contract->id])
        ->assertSee(__('budget.no_versions'))
        ->call('saveVersion')
        ->assertSee(__('budget.original_saved'))
        ->assertSeeHtml('data-test="versions-table"');

    expect(BudgetVersion::query()->where('contract_id', $contract->id)->count())->toBe(1);
});
