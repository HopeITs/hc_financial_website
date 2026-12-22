<?php

use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherType;
use App\Livewire\ExcelTools;
use App\Livewire\MicroProjectFiles;
use App\Livewire\MicroProjectsHome;
use App\Models\Donor;
use App\Models\GlBudgetLine;
use App\Models\GlProject;
use App\Models\MicroLoan;
use App\Models\MicroQuote;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WebUserRole;
use App\Services\Entries\Advances;
use App\Services\Home\WaitingWork;
use App\Services\Ledger\LineDraft;
use App\Services\Ledger\NetAssets;
use App\Services\Ledger\VoucherApprovals;
use App\Services\Loans\LoanException;
use App\Services\Loans\MicroFiles;
use App\Services\Loans\MicroLoans;
use App\Services\Loans\MicroOverview;
use App\Services\Loans\MicroPurchases;
use App\Services\Projects\ProjectAccess;
use App\Services\Signatures\Signatures;
use App\Services\Treasury\MonthlyRates;
use App\Support\AmountInWords;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('legacy');
    createLegacyHomeSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    seedChartWithTestProjects();

    GlBudgetLine::query()->create(['key' => 'F2F|Micro grants', 'project_code' => 'F2F', 'name' => 'Micro grants', 'account_code' => '5413', 'budget' => 100000, 'currency' => 'USD']);

    $this->accountant = mfUser(RoleId::Accountant, 'Ann');
    $this->manager = mfUser(RoleId::FinancialManager, 'Fadi');
    $this->program = mfUser(RoleId::Employee, 'Paula');
    WebUserRole::query()->create(['user_id' => $this->program->getKey(), 'role_id' => RoleId::ProgramManager->value]);
    app(MonthlyRates::class)->set('2026-05', 'SYP', '15000', null, $this->manager);
});

function mfUser(RoleId $role, string $name): User
{
    return User::query()->findOrFail(createFinanceUser($name, 'secret pass', $role->name, $role->value));
}

/** A file of 1,000 USD for Huda on F2F, half to repay at 50 USD a month, with its purchase list. */
function mfFile(User $by): MicroLoan
{
    return app(MicroFiles::class)->save($by, null, [
        'beneficiary' => 'Huda Saleh', 'name_en' => 'Huda Saleh', 'national_number' => '0102', 'mobile' => '0944 123 456',
        'project_number' => '3520', 'profession' => 'Upholstery', 'address' => 'Aleppo', 'funding' => 'project:F2F', 'currency' => 'USD',
        'requested_amount' => '1000', 'recovery_percent' => '50', 'instalment_amount' => '50',
    ], [['name' => 'Sewing machine', 'kind' => 'Juki', 'quantity' => '1', 'condition' => 'new']]);
}

/** The same file with two quotes, approved by the Program Manager and the Financial Manager. */
function mfApproved(User $by, User $program, User $manager): MicroLoan
{
    $files = app(MicroFiles::class);
    $file = mfFile($by);
    $files->addQuote($by, $file, 'Huda', MicroQuote::BENEFICIARY, '2026-05-01', '1000', 'USD', null);
    $files->addQuote($by, $file, 'Abu Sami', MicroQuote::MERCHANT, '2026-05-02', '1050', 'USD', null);
    $files->submit($file);
    $files->approve($program, $file);

    return $files->approve($manager, $file->fresh());
}

it('keeps a file with no voucher until its payment order is approved in turn', function () {
    $files = app(MicroFiles::class);
    $file = mfFile($this->accountant);

    expect($file->stage)->toBe(MicroLoan::DRAFT)
        ->and($file->items()->count())->toBe(1)
        ->and(fn () => $files->submit($file))->toThrow(LoanException::class);

    $files->addQuote($this->accountant, $file, 'Huda', MicroQuote::BENEFICIARY, '2026-05-01', '1000', 'USD', null);
    expect(fn () => $files->submit($file))->toThrow(LoanException::class);

    $files->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '2026-05-02', '1050', 'USD', null);
    $file = $files->submit($file);

    // The Financial Manager comes after the Program Manager; 1,000 USD needs no General Manager.
    expect(fn () => $files->approve($this->manager, $file))->toThrow(LoanException::class);
    $file = $files->approve($this->program, $file);
    expect($file->stage)->toBe(MicroLoan::SUBMITTED)->and($files->nextRole($file))->toBe(RoleId::FinancialManager);

    $file = $files->approve($this->manager, $file);
    expect($file->stage)->toBe(MicroLoan::APPROVED)
        ->and(Voucher::query()->count())->toBe(0)
        ->and(fn () => $files->save($this->accountant, $file, ['beneficiary' => 'X'], []))->toThrow(LoanException::class);
});

it('signs the payment order on its approval, on the form beside the manager\'s name', function () {
    (require database_path('migrations/2026_12_18_090000_create_signature_tables.php'))->up();
    (require database_path('migrations/2026_12_22_090000_bind_signatures_to_their_papers.php'))->up();
    $signatures = app(Signatures::class);
    $signatures->setUp($this->manager, 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nsigned"), '2468', '2468');
    $files = app(MicroFiles::class);
    $file = mfFile($this->accountant);
    $files->addQuote($this->accountant, $file, 'Huda', MicroQuote::BENEFICIARY, '2026-05-01', '1000', 'USD', null);
    $files->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '2026-05-02', '1050', 'USD', null);
    $files->submit($file);
    $files->approve($this->program, $file);

    Livewire::actingAs($this->manager)->withQueryParams(['file' => (string) $file->id])->test(MicroProjectFiles::class)
        ->set('signPin', '1111')->call('approve')
        ->assertSet('problems', [__('signatures.problem.wrong_pin')])
        ->set('signPin', '2468')->call('approve')
        ->assertSet('problems', [])
        ->assertSeeHtml('data-test="signed-approved_4"');

    expect($file->fresh()->stage)->toBe(MicroLoan::APPROVED);

    $this->actingAs($this->accountant)->get(route('micro.files.print', ['file' => $file->id, 'form' => 'order']))
        ->assertOk()->assertSeeHtml('data-test="print-signed-finance"')->assertDontSeeHtml('data-test="print-signed-manager"');
});

it('approves a file above 2,000 USD with the Program Manager and the Financial Manager only, never the General Manager', function () {
    $files = app(MicroFiles::class);
    $file = $files->save($this->accountant, null, [
        'beneficiary' => 'Huda Saleh', 'name_en' => 'Huda Saleh', 'national_number' => '0102', 'mobile' => '0944 123 456',
        'project_number' => '3521', 'profession' => 'Bakery', 'address' => 'Aleppo', 'funding' => 'project:F2F', 'currency' => 'USD',
        'requested_amount' => '2500', 'recovery_percent' => '50', 'instalment_amount' => '50',
    ], [['name' => 'Oven', 'kind' => 'Gas', 'quantity' => '1', 'condition' => 'new']]);
    $files->addQuote($this->accountant, $file, 'Huda', MicroQuote::BENEFICIARY, '2026-05-01', '2500', 'USD', null);
    $files->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '2026-05-02', '2600', 'USD', null);
    $file = $files->submit($file);

    $file = $files->approve($this->program, $file);
    expect($files->nextRole($file))->toBe(RoleId::FinancialManager);

    $file = $files->approve($this->manager, $file);
    expect($file->stage)->toBe(MicroLoan::APPROVED)
        ->and($files->nextRole($file))->toBeNull()
        ->and(array_column($file->approvals, 'role'))->toBe([RoleId::ProgramManager->value, RoleId::FinancialManager->value]);
});

it('pays the purchases of an approved file only, the file standing for the request above the limit', function () {
    $purchases = app(MicroPurchases::class);
    $draft = mfFile($this->accountant);

    expect(fn () => $purchases->payInvoice($this->accountant, $draft, [
        'date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '600', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة',
    ]))->toThrow(LoanException::class);

    $file = mfApproved($this->accountant, $this->program, $this->manager);

    // 9,000,000 SYP at the month's 15,000 is a 600 USD invoice, above the 500 USD limit, with no request. A project's
    // invoice is spent in full on the grants, on the project's budget line (finance decision of 2026-11-25).
    $invoice = $purchases->payInvoice($this->accountant, $file, [
        'date' => '2026-05-10', 'cash_account' => '1112', 'amount' => '9,000,000', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة خياطة',
    ]);
    $voucher = Voucher::query()->with('lines')->findOrFail($invoice->voucher_id);

    expect($voucher->type)->toBe(VoucherType::Payment)
        ->and($voucher->micro_loan_id)->toBe($file->id)
        ->and($voucher->request_id)->toBeNull()
        ->and($voucher->lines->map(fn ($line): array => [$line->account_code, $line->budget_line_key, $line->currency, (string) $line->debit_orig, (string) $line->credit_orig, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
            ['5413', 'F2F|Micro grants', 'USD', '600.00', '0.00', '600.00', '0.00'],
            ['1112', null, 'SYP', '0.00', '9000000.00', '0.00', '600.00'],
        ])
        ->and((string) $invoice->loan_amount)->toBe('600.00');
});

it('pays a pound loan in dollars at the month\'s rate or a typed one, the loan staying in pounds', function () {
    $files = app(MicroFiles::class);
    $file = $files->save($this->accountant, null, [
        'beneficiary' => 'Rami', 'funding' => 'project:F2F', 'currency' => 'SYP', 'rate' => '15000',
        'requested_amount' => '7500000', 'recovery_percent' => '50', 'instalment_amount' => '375000',
    ], [['name' => 'Generator', 'kind' => '9 kW', 'quantity' => '1', 'condition' => 'new']]);
    $files->addQuote($this->accountant, $file, 'Rami', MicroQuote::BENEFICIARY, '2026-05-01', '7500000', 'SYP', null);
    $files->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '2026-05-02', '7800000', 'SYP', null);
    $files->submit($file);
    $files->approve($this->program, $file);
    $file = $files->approve($this->manager, $file->fresh());

    $purchases = app(MicroPurchases::class);
    // 200 USD at May's 15,000 is 3,000,000 pounds of the loan; 100 USD at a typed 16,000 is 1,600,000.
    $monthly = $purchases->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '200', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'مولدة']);
    $typed = $purchases->payInvoice($this->accountant, $file, ['date' => '2026-05-11', 'cash_account' => '1111', 'amount' => '100', 'rate' => '16,000', 'merchant' => 'Abu Sami', 'number' => 'F-2', 'description_ar' => 'كابلات']);

    expect([(string) $monthly->loan_amount, (string) $monthly->usd, $monthly->currency])->toBe(['3000000.00', '200.00', 'USD'])
        ->and((string) $typed->loan_amount)->toBe('1600000.00')
        ->and(Voucher::query()->with('lines')->findOrFail($monthly->voucher_id)->lines->map(fn ($line): array => [$line->account_code, $line->currency, (string) $line->debit_orig, (string) $line->credit_orig, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
            ['5413', 'SYP', '3000000.00', '0.00', '200.00', '0.00'],
            ['1111', 'USD', '0.00', '200.00', '0.00', '200.00'],
        ])
        ->and($purchases->totals($file->fresh())['invoiced'])->toBe('4600000.00');
});

it('buys through an advance, takes back what is left, and opens the loan when the protocol is signed', function () {
    $purchases = app(MicroPurchases::class);
    $file = mfApproved($this->accountant, $this->program, $this->manager);

    $purchases->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '300', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']);
    $advance = $purchases->giveAdvance($this->accountant, $file, ['date' => '2026-05-11', 'cash_account' => '1111', 'amount' => '800', 'person' => 'Rami']);
    $purchases->invoiceFromAdvance($this->accountant, $file, $advance->id, ['date' => '2026-05-12', 'amount' => '700', 'merchant' => 'Al Nour', 'number' => 'N-7', 'description_ar' => 'طاولة']);

    expect(fn () => $purchases->invoiceFromAdvance($this->accountant, $file, $advance->id, ['date' => '2026-05-12', 'amount' => '150', 'merchant' => 'X', 'number' => '1', 'description_ar' => 'Y']))->toThrow(LoanException::class)
        ->and(fn () => $purchases->close($this->accountant, $file, ['signed_on' => '2026-06-01']))->toThrow(LoanException::class);

    $return = $purchases->returnAdvance($this->accountant, $file, $advance->id, ['date' => '2026-05-13', 'amount' => '100']);
    expect(Voucher::query()->find($return->voucher_id)->type)->toBe(VoucherType::Receipt)
        ->and($purchases->totals($file))->toMatchArray(['invoiced' => '1000.00', 'invoiced_usd' => '1000.00', 'open_advances' => '0.00'])
        ->and(fn () => $purchases->close($this->accountant, $file, ['signed_on' => '2026-06-01', 'trust_bond' => '999']))->toThrow(LoanException::class);

    $file = $purchases->close($this->accountant, $file, ['signed_on' => '2026-06-01']);
    $grant = Voucher::query()->with('lines')->findOrFail($file->closing_voucher_id);

    expect($file->stage)->toBe(MicroLoan::ACTIVE)
        ->and([(string) $file->loan_amount, (string) $file->grant_amount, (string) $file->book_usd])->toBe(['500.00', '500.00', '500.00'])
        ->and($file->loan_date->toDateString())->toBe('2026-05-12')
        // The 50 % to repay moves from the grants to the loan; the grants' credit has no budget line, so the donor's
        // report keeps the 1,000 USD of invoices in full.
        ->and($grant->lines->map(fn ($line): array => [$line->account_code, $line->budget_line_key, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
            ['1204', null, '500.00', '0.00'],
            ['5413', null, '0.00', '500.00'],
        ])
        ->and(DB::table('gl_voucher_lines')->where('budget_line_key', 'F2F|Micro grants')->sum('debit_usd'))->toEqual(1000)
        ->and($file->instalments()->count())->toBe(10)
        ->and($file->instalments()->first()->due_date->toDateString())->toBe('2026-08-01');

    // The loan is repaid like any other: 50 USD off 1204 at its book dollars.
    $receipt = app(MicroLoans::class)->receive($file->fresh(), CarbonImmutable::parse('2026-08-02'), '50', '1111', 5);
    expect($receipt->lines->pluck('account_code')->all())->toBe(['1111', '1204'])
        ->and($file->fresh()->owed())->toBe('450.00');
});

it('lists a file\'s advance with every open advance, apart from the staff\'s, and settles it on its file only', function () {
    $purchases = app(MicroPurchases::class);
    $file = mfApproved($this->accountant, $this->program, $this->manager);
    $advance = $purchases->giveAdvance($this->accountant, $file, ['date' => '2026-05-11', 'cash_account' => '1111', 'amount' => '800', 'person' => 'Rami']);
    $purchases->invoiceFromAdvance($this->accountant, $file, $advance->id, ['date' => '2026-05-12', 'amount' => '300', 'merchant' => 'Al Nour', 'number' => 'N-7', 'description_ar' => 'طاولة']);
    // A staff advance to the same person on the same project stays its own row.
    ledgerApprovedVoucher(['type' => VoucherType::Payment], [
        new LineDraft('1201', 'USD', debit: 50, projectCode: 'F2F', fundSource: FundSource::DonorGrant, contact: 'Rami'),
        new LineDraft('1111', 'USD', credit: 50, projectCode: 'F2F', fundSource: FundSource::DonorGrant),
    ]);

    $open = collect(app(Advances::class)->open())->keyBy('key');
    $onFile = $open['micro:'.$advance->id];

    expect($open)->toHaveCount(2)
        ->and($onFile)->toMatchArray(['person' => 'Rami', 'project' => 'F2F', 'advanced' => '800.00', 'settled' => '300.00', 'open' => '500.00', 'file' => $file->id, 'file_label' => 'Huda Saleh'])
        ->and($open->firstWhere('file', null))->toMatchArray(['person' => 'Rami', 'open' => '50.00'])
        ->and(app(Advances::class)->preview('micro:'.$advance->id, '2026-05-20', [], true, '1111', '', '')['problems'])->toBe([__('advances.settle_on_file', ['file' => 'Huda Saleh'])]);

    $purchases->returnAdvance($this->accountant, $file, $advance->id, ['date' => '2026-05-13', 'amount' => '500']);

    expect(collect(app(Advances::class)->open())->pluck('key')->all())->not->toContain('micro:'.$advance->id);
});

it('opens the purchases again when the grant voucher of the closing is rejected', function () {
    $purchases = app(MicroPurchases::class);
    $file = mfApproved($this->accountant, $this->program, $this->manager);
    $purchases->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']);
    $file = $purchases->close($this->accountant, $file, ['signed_on' => '2026-06-01']);

    app(VoucherApprovals::class)->reject(Voucher::query()->findOrFail($file->closing_voucher_id), $this->manager, 'Wrong date');

    expect($file->fresh()->stage)->toBe(MicroLoan::APPROVED)
        ->and($file->instalments()->count())->toBe(0)
        ->and($file->fresh()->closing_voucher_id)->toBeNull();
});

it('creates a file from the screen, lets only the next approver approve, and prints its forms', function () {
    Livewire::actingAs($this->accountant)->test(MicroProjectFiles::class)
        ->call('newFile')
        ->set('form.beneficiary', 'Samir')->set('form.funding', 'project:F2F')->set('form.currency', 'USD')
        ->set('form.requested_amount', '2000')
        ->assertSet('form.instalment_amount', '10')
        ->set('items.0.name', 'Oven')
        ->call('saveFile')
        ->assertSet('problems', [])
        ->assertSee(__('micro.saved'));

    $file = MicroLoan::query()->sole();
    app(MicroFiles::class)->addQuote($this->accountant, $file, 'Samir', MicroQuote::BENEFICIARY, '', '2000', 'USD', null);
    app(MicroFiles::class)->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '', '2100', 'USD', null);

    Livewire::actingAs($this->accountant)->test(MicroProjectFiles::class, ['file' => (string) $file->id])
        ->call('submit')->assertSet('problems', [])
        ->assertDontSeeHtml('data-test="approve"');

    Livewire::actingAs($this->manager)->test(MicroProjectFiles::class, ['file' => (string) $file->id])
        ->assertDontSeeHtml('data-test="approve"')
        ->call('approve')->assertSet('problems', [__('micro.problem.not_your_step')]);

    Livewire::actingAs($this->program)->test(MicroProjectFiles::class, ['file' => (string) $file->id])
        ->assertSeeHtml('data-test="approve"')
        ->call('approve')->assertSet('problems', []);

    $this->withoutVite();
    $this->actingAs($this->accountant)->get(route('micro.files.print', ['file' => $file->id, 'form' => 'order']))
        ->assertOk()->assertSee('طلب صرف')->assertSee('Samir');
    $this->actingAs($this->accountant)->get(route('micro.files.print', ['file' => $file->id, 'form' => 'bond']))
        ->assertOk()->assertSee('فقط ألفان دولار أمريكي لا غير');
    $this->actingAs(mfUser(RoleId::Cashier, 'Carl'))->get(route('micro.files.print', ['file' => $file->id, 'form' => 'order']))->assertForbidden();
});

it('prints the delivery protocol on the organisation\'s form, with the donor\'s logo, the total in words and each invoice', function () {
    Storage::fake('local');
    (require database_path('migrations/2026_11_28_100000_add_logo_to_gl_donors.php'))->up();
    Storage::disk('local')->put('donor-logos/cp.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    $donor = Donor::query()->create(['code' => 'CARPL', 'name_en' => 'Caritas Poland', 'name_ar' => 'كاريتاس بولندا', 'type' => 'church_agency', 'logo_path' => 'donor-logos/cp.png']);

    $file = mfApproved($this->accountant, $this->program, $this->manager);
    app(MicroPurchases::class)->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => '1450', 'description_ar' => 'مولدة 9000 واط', 'description_en' => '9000-watt generator']);

    $this->withoutVite();
    $this->actingAs($this->accountant)->get(route('micro.files.print', ['file' => $file->id, 'form' => 'protocol']))
        ->assertOk()
        ->assertSee('data-test="delivery-protocol"', false)
        ->assertSee($donor->logoUrl(), false)
        ->assertSee('Protocol of Delivery')
        ->assertSee('Huda Saleh')
        ->assertSee('9000-watt generator')
        ->assertSee('invoice 1450')
        ->assertSee('فقط أربعمائة دولار أمريكي لا غير')
        ->assertSee('funded by Caritas Poland')
        ->assertSee('تموله كاريتاس بولندا');

    $this->actingAs($this->accountant)->get($donor->logoUrl())->assertOk();
});

it('writes the new pound in words', function () {
    $words = new AmountInWords;

    expect($words->arabic('687400', 'SYP_NEW'))->toBe('فقط ستمائة وسبعة وثمانون ألف وأربعمائة ليرة سورية جديدة لا غير')
        ->and($words->english('687400', 'SYP_NEW'))->toBe('Only six hundred eighty-seven thousand four hundred new Syrian pounds');
});

it('writes amounts in words in Arabic and English', function () {
    $words = new AmountInWords;

    expect($words->arabic('58500000', 'SYP'))->toBe('فقط ثمانية وخمسون مليون وخمسمائة ألف ليرة سورية لا غير')
        ->and($words->arabic('200000', 'SYP'))->toBe('فقط مئتا ألف ليرة سورية لا غير')
        ->and($words->english('3015.50', 'USD'))->toBe('Only three thousand fifteen US dollars and 50/100');
});

it('shows the section in one place: the files at each step, what waits for whom, and the latest loans', function () {
    $files = app(MicroFiles::class);
    mfFile($this->accountant);
    $waiting = mfFile($this->accountant);
    $files->addQuote($this->accountant, $waiting, 'Huda', MicroQuote::BENEFICIARY, '', '1000', 'USD', null);
    $files->addQuote($this->accountant, $waiting, 'Abu Sami', MicroQuote::MERCHANT, '', '1050', 'USD', null);
    $files->submit($waiting);
    $ready = mfApproved($this->accountant, $this->program, $this->manager);
    app(MicroPurchases::class)->payInvoice($this->accountant, $ready, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']);

    expect(app(MicroOverview::class)->steps($this->accountant))->toBe(['draft' => 1, 'submitted' => 1, 'approved' => 0, 'ready' => 1, 'active' => 0]);

    $page = Livewire::actingAs($this->program)->test(MicroProjectsHome::class)
        ->assertSeeHtml('data-test="step-count-ready"')
        ->assertSeeHtml('data-test="waiting-approve"');
    expect($page->html())->toContain('Huda Saleh');

    Livewire::actingAs($this->accountant)->test(MicroProjectsHome::class)
        ->assertSeeHtml('data-test="waiting-ready"')
        ->assertDontSeeHtml('data-test="waiting-approve"');

    $home = collect(app(WaitingWork::class)->for($this->program))->pluck('count', 'key');
    expect($home['inbox'])->toBe(1)->and($home)->not->toHaveKey('micro_approve');

    // The files screen opens on a step, finds a file by its number, and opens a new file from a link.
    Livewire::withQueryParams(['show' => 'ready'])->actingAs($this->accountant)->test(MicroProjectFiles::class)
        ->assertSeeHtml('data-test="file-row-'.$ready->id.'"')
        ->assertDontSeeHtml('data-test="file-row-'.$waiting->id.'"')
        ->set('show', 'all')->set('search', 'nobody')
        ->assertDontSeeHtml('data-test="file-row-'.$ready->id.'"');

    Livewire::withQueryParams(['file' => 'new'])->actingAs($this->accountant)->test(MicroProjectFiles::class)
        ->assertSeeHtml('data-test="file-panel"')
        ->assertSeeHtml('data-test="current-step"');
});

it('imports beneficiaries\' files from Excel, all or none, and changes a file still being prepared', function () {
    // project_number, beneficiary, name_en, national_number, mobile, partners, profession, address, project, fund_funder, fund_city,
    // currency, rate, requested_amount, seizure_fee, recovery_percent, instalment_amount, interval
    $samir = ['3600', 'Samir', 'Samir', '0102', '0944 111 222', '', 'Bakery', 'Aleppo', 'F2F', '', '', 'USD', '', '2500', '', '50', '', '1'];
    $rana = ['3601', 'Rana', '', '', '', '', 'Sewing', 'Aleppo', 'F2F', '', '', 'SYP', '15000', '37500000', '0', '50', '187500', '1'];
    $broken = ['3602', '', '', '', '', '', '', '', 'NOPE', '', '', 'EUR', '', '0', '', '', '', ''];

    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir], ['row' => 3, 'cells' => $broken]])
        ->assertSee(__('loans.problem.beneficiary'))
        ->call('save')->assertNotDispatched('excel-imported');

    expect(MicroLoan::query()->count())->toBe(0);

    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir], ['row' => 3, 'cells' => $rana]])
        ->call('save')->assertDispatched('excel-imported');

    $file = MicroLoan::query()->where('project_number', '3600')->sole();
    expect($file->stage)->toBe(MicroLoan::DRAFT)
        ->and((string) $file->instalment_amount)->toBe('12.50')
        ->and(MicroLoan::query()->where('project_number', '3601')->sole()->currency)->toBe('SYP')
        ->and(Voucher::query()->count())->toBe(0);

    // The same project number changes the file and keeps its purchase list.
    $file->items()->create(['name' => 'Oven', 'quantity' => 1, 'condition' => 'new', 'sort' => 1]);
    $samir[13] = '3000';
    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir]])
        ->call('save')->assertDispatched('excel-imported');

    expect((string) $file->fresh()->requested_amount)->toBe('3000.00')
        ->and($file->items()->pluck('name')->all())->toBe(['Oven'])
        ->and(MicroLoan::query()->count())->toBe(2);
});

it('takes the purchase list from an optional second sheet, by project number, and leaves files already sent as they are', function () {
    $samir = ['3600', 'Samir', '', '', '', '', 'Bakery', 'Aleppo', 'F2F', '', '', 'USD', '', '2500', '', '50', '', '1'];
    $items = [
        ['row' => 2, 'cells' => ['3600', 'Oven', 'Industrial', '1', 'new']],
        ['row' => 3, 'cells' => ['3600', 'Table', '', '2', 'مستعمل']],
    ];

    // An item of no file of the first sheet holds the whole import back.
    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir]])
        ->set('extra', [...$items, ['row' => 4, 'cells' => ['9999', 'Chair', '', '1', 'new']]])
        ->assertSeeHtml('data-test="excel-extra-problems"')
        ->call('save')->assertNotDispatched('excel-imported');

    expect(MicroLoan::query()->count())->toBe(0);

    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir]])
        ->set('extra', $items)
        ->call('save')->assertDispatched('excel-imported');

    $file = MicroLoan::query()->sole();
    expect($file->items()->get()->map(fn ($item): array => [$item->name, (string) $item->quantity, $item->condition])->all())
        ->toBe([['Oven', '1.00', 'new'], ['Table', '2.00', 'used']]);

    // Once sent for approval, the file is left as it is, and its purchase list cannot change from Excel.
    app(MicroFiles::class)->addQuote($this->accountant, $file, 'Samir', MicroQuote::BENEFICIARY, '', '2500', 'USD', null);
    app(MicroFiles::class)->addQuote($this->accountant, $file, 'Abu Sami', MicroQuote::MERCHANT, '', '2600', 'USD', null);
    app(MicroFiles::class)->submit($file);
    $samir[13] = '9000';

    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir]])
        ->call('save')->assertDispatched('excel-imported');
    expect((string) $file->fresh()->requested_amount)->toBe('2500.00');

    Livewire::actingAs($this->accountant)->test(ExcelTools::class, ['kind' => 'micro_files'])
        ->set('rows', [['row' => 2, 'cells' => $samir]])
        ->set('extra', $items)
        ->call('save')->assertNotDispatched('excel-imported');
});

it('shows a project manager only the files of their own projects', function () {
    $file = mfFile($this->accountant);
    $pm = mfUser(RoleId::ProjectManager, 'Pam');
    // A person's projects are their codes (ProjectAccess::limitedTo).
    $f2f = 'F2F';
    $other = (string) GlProject::query()->where('code', '!=', 'F2F')->where('is_general_account', false)->value('code');

    $this->mock(ProjectAccess::class, fn ($mock) => $mock->shouldReceive('limitedTo')->andReturn([$other]));

    expect(MicroLoan::query()->visibleTo($pm)->count())->toBe(0)
        ->and(MicroLoan::query()->visibleTo($this->accountant)->count())->toBe(0);

    Livewire::actingAs($pm)->test(MicroProjectFiles::class)
        ->assertDontSee('Huda Saleh')
        ->call('select', $file->id)
        ->assertNotFound();

    $this->mock(ProjectAccess::class, fn ($mock) => $mock->shouldReceive('limitedTo')->andReturn([$f2f]));

    expect(MicroLoan::query()->visibleTo($pm)->pluck('id')->all())->toBe([$file->id]);
});

it('leaves paying from a file to the accountants, not the project manager who prepares it', function () {
    $ready = mfApproved($this->accountant, $this->program, $this->manager);
    $pm = mfUser(RoleId::ProjectManager, 'Pam');
    $this->mock(ProjectAccess::class, fn ($mock) => $mock->shouldReceive('limitedTo')->andReturn(null));

    Livewire::actingAs($pm)->test(MicroProjectFiles::class)
        ->call('select', $ready->id)
        ->assertDontSeeHtml('data-test="invoice-form"')
        ->assertDontSeeHtml('data-test="close-form"')
        ->call('payInvoice')
        ->assertForbidden();

    Livewire::actingAs($this->accountant)->test(MicroProjectFiles::class)
        ->call('select', $ready->id)
        ->assertSeeHtml('data-test="invoice-form"');
});

it('closes a file whose invoices were booked on the loan before 2026-11-25 by moving the grant share to the grants', function () {
    $purchases = app(MicroPurchases::class);
    $file = mfApproved($this->accountant, $this->program, $this->manager);
    $invoice = $purchases->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']);

    // As the earlier rule booked it: the whole invoice on the loan, with no budget line.
    DB::table('gl_voucher_lines')->where('voucher_id', $invoice->voucher_id)->where('account_code', '5413')->update(['account_code' => '1204', 'budget_line_key' => null, 'fund_source' => 'donor_grant']);

    $file = $purchases->close($this->accountant, $file, ['signed_on' => '2026-06-01']);
    $closing = Voucher::query()->with('lines')->findOrFail($file->closing_voucher_id);

    expect($closing->lines->map(fn ($line): array => [$line->account_code, $line->budget_line_key, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
        ['5413', 'F2F|Micro grants', '200.00', '0.00'],
        ['1204', null, '0.00', '200.00'],
    ])->and((string) $file->loan_amount)->toBe('200.00');
});

it('refuses a project\'s invoice when the project has no grants budget line', function () {
    $file = mfApproved($this->accountant, $this->program, $this->manager);
    GlBudgetLine::query()->whereKey('F2F|Micro grants')->delete();

    expect(fn () => app(MicroPurchases::class)->payInvoice($this->accountant, $file, ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']))
        ->toThrow(LoanException::class);
});

it('spends an instalment fund\'s invoice in full on the grants too, and moves the share to repay at closing', function () {
    $purchases = app(MicroPurchases::class);
    $file = mfApproved($this->accountant, $this->program, $this->manager);
    // The same file funded from Caritas's fund in Aleppo, which holds 1,000 USD of repayments.
    $file->update(['project_code' => null, 'funder' => 'Caritas', 'city' => 'Aleppo']);
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-05-01'), 'type' => VoucherType::Receipt, 'description' => 'Repayments'], [
        new LineDraft('1111', 'USD', debit: 1000, donor: 'Caritas', restriction: NetAssets::RESTRICTED, fundSource: FundSource::RecoveredLoans),
        new LineDraft('1204', 'USD', credit: 1000, donor: 'Caritas', restriction: NetAssets::RESTRICTED, fundSource: FundSource::RecoveredLoans, contact: 'Earlier beneficiaries'),
    ]);

    $invoice = $purchases->payInvoice($this->accountant, $file->fresh(), ['date' => '2026-05-10', 'cash_account' => '1111', 'amount' => '400', 'merchant' => 'Abu Sami', 'number' => 'F-1', 'description_ar' => 'ماكينة']);

    expect(Voucher::query()->with('lines')->findOrFail($invoice->voucher_id)->lines->map(fn ($line): array => [$line->account_code, $line->budget_line_key, $line->donor, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
        ['5413', null, 'Caritas', '400.00', '0.00'],
        ['1111', null, 'Caritas', '0.00', '400.00'],
    ]);

    $file = $purchases->close($this->accountant, $file->fresh(), ['signed_on' => '2026-06-01']);

    expect(Voucher::query()->with('lines')->findOrFail($file->closing_voucher_id)->lines->map(fn ($line): array => [$line->account_code, (string) $line->debit_usd, (string) $line->credit_usd])->all())->toBe([
        ['1204', '200.00', '0.00'],
        ['5413', '0.00', '200.00'],
    ])->and((string) $file->loan_amount)->toBe('200.00');
});
