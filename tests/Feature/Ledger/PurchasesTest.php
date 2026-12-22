<?php

use App\Enums\RoleId;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Livewire\Purchases;
use App\Models\LedgerRequest;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Models\WebUserRole;
use App\Services\Entries\EntryException;
use App\Services\Ledger\VoucherApprovals;
use App\Services\Purchasing\PurchaseFiles;
use App\Services\Purchasing\PurchasePayments;
use App\Services\Search\GlobalSearch;
use App\Services\Signatures\Signatures;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_create_request_module_tables.php'))->up();
    (require database_path('migrations/2026_11_24_100000_create_purchase_files.php'))->up();
    (require database_path('migrations/2026_12_11_090000_make_purchase_files_their_own_request.php'))->up();
    (require database_path('migrations/2026_11_25_090000_create_gl_recurring_payments_table.php'))->up();
    (require database_path('migrations/2026_11_25_100000_create_payroll_tables.php'))->up();
    (require database_path('migrations/2026_11_25_110000_create_project_revenues.php'))->up();
    seedChartWithTestProjects();
    Carbon::setTestNow('2026-11-24 10:00:00');
});

function puUser(RoleId $role, string $name): User
{
    $legacy = $role->isWebOnly() ? RoleId::Employee : $role;
    $id = createFinanceUser($name, 'secret pass', $legacy->name, $legacy->value);

    if ($role->isWebOnly()) {
        WebUserRole::create(['user_id' => $id, 'role_id' => $role]);
    }

    return User::query()->findOrFail($id);
}

/** A purchase of two lines on F2F's maintenance line: 10 × 50 and 1 × $second, in USD. The file is its own request. */
function puPurchase(User $by, string $second = '100'): Purchase
{
    return app(PurchaseFiles::class)->create($by, [
        'project' => 'F2F', 'kind' => Purchase::GOODS, 'title' => 'Paint and brushes', 'currency' => 'USD', 'location' => 'Aleppo',
    ], [
        ['budget_line' => 'F2F|Maintenance', 'description' => 'Paint', 'unit' => 'can', 'quantity' => '10', 'estimated_price' => '50'],
        ['budget_line' => 'F2F|Maintenance', 'description' => 'Brushes', 'unit' => 'pc', 'quantity' => '1', 'estimated_price' => $second],
    ]);
}

/** @param list<string> $prices */
function puQuote(User $by, Purchase $purchase, string $supplier, array $prices): void
{
    $items = $purchase->items()->get();
    $rows = [];
    foreach ($items as $index => $item) {
        $rows[$item->id] = ['price' => $prices[$index], 'brand' => ''];
    }

    app(PurchaseFiles::class)->addQuote($by, $purchase->refresh(), ['supplier' => $supplier, 'quoted_on' => '2026-11-24'], $rows, null);
}

/** Awards the lowest of two quotes (600 USD with 25 of other charges) and approves the order: Program Manager, then Financial Manager. */
function puOrdered(User $by, User $program, User $manager): Purchase
{
    $files = app(PurchaseFiles::class);
    $purchase = puPurchase($by);
    puQuote($by, $purchase, 'Al Nour', ['55', '90']);
    puQuote($by, $purchase, 'Al Amal', ['48', '95']);
    $files->submitOrder($purchase->refresh(), $purchase->quotes()->where('supplier', 'Al Amal')->sole()->id, 'Lowest price', '25');
    $files->approve($program, $purchase->refresh());

    return $files->approve($manager, $purchase->refresh());
}

it('buys with the file as its own request: quotes by value, the lowest bid, one approval of the order, received and paid on the budget lines', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $fatima = puUser(RoleId::FinancialManager, 'Fatima');
    $paula = puUser(RoleId::ProgramManager, 'Paula');
    $files = app(PurchaseFiles::class);
    $purchase = puPurchase($ann);

    // 600 USD estimated: two quotes.
    expect($files->quotesNeeded($purchase->refresh()))->toBe(2);

    puQuote($ann, $purchase, 'Al Nour', ['55', '90']);
    expect(fn () => $files->submitOrder($purchase->refresh(), $purchase->quotes()->first()->id, 'Lowest', ''))
        ->toThrow(EntryException::class);

    puQuote($ann, $purchase, 'Al Amal', ['48', '95']);
    $comparison = $files->comparison($purchase->refresh());
    $lowest = $purchase->quotes()->where('supplier', 'Al Amal')->sole();

    expect($comparison['lowest'])->toBe($lowest->id)
        ->and(array_column($comparison['quotes'], 'total'))->toBe(['640.00', '575.00']);

    $files->submitOrder($purchase->refresh(), $lowest->id, 'Lowest price', '25');
    expect($files->orderTotal($purchase->refresh()))->toBe('600.00')
        ->and($files->nextRole($purchase))->toBe(RoleId::ProgramManager)
        ->and($files->mayApprove($ann, $purchase))->toBeFalse()
        ->and($purchase->request_id)->toBeNull();

    // The Program Manager first, then the Financial Manager: the one approval of the file.
    expect(fn () => $files->approve($fatima, $purchase))->toThrow(EntryException::class);
    $files->approve($paula, $purchase);
    expect($purchase->refresh()->stage)->toBe(Purchase::SUBMITTED)->and($files->nextRole($purchase))->toBe(RoleId::FinancialManager);

    $files->approve($fatima, $purchase);
    expect($purchase->refresh()->stage)->toBe(Purchase::ORDERED)
        ->and($purchase->ordered_on->toDateString())->toBe('2026-11-24');

    // The last approval makes the file's approved request, with the order's approvals.
    $request = LedgerRequest::query()->findOrFail($purchase->request_id);
    expect($request->status)->toBe(LedgerRequest::APPROVED)
        ->and($request->project_code)->toBe('F2F')
        ->and(Money::normalize($request->amount))->toBe('600.00')
        ->and($request->lines()->pluck('budget_line_key')->all())->toBe(['F2F|Maintenance'])
        ->and($request->approvals()->get()->map(fn ($approval) => $approval->role_id)->all())->toBe([RoleId::ProgramManager, RoleId::FinancialManager]);

    $received = $purchase->items()->get()->mapWithKeys(fn ($item) => [$item->id => ['received_quantity' => (string) $item->quantity, 'condition' => 'Good']])->all();

    // An invoice that differs from the order needs the reason.
    expect(fn () => $files->receive($purchase, ['received_on' => '2026-11-26', 'invoice_number' => 'F-77', 'invoice_amount' => '610', 'accepted' => true], $received))
        ->toThrow(EntryException::class);

    $files->receive($purchase->refresh(), ['received_on' => '2026-11-26', 'invoice_number' => 'F-77', 'invoice_amount' => '600', 'accepted' => true], $received);
    $voucher = app(PurchasePayments::class)->pay($ann, $purchase->refresh(), ['method' => 'cash', 'date' => '2026-11-26', 'account' => '1111', 'center' => 'Science Zone Aleppo'], []);

    $lines = VoucherLine::query()->where('voucher_id', $voucher->id)->orderBy('line_no')->get()
        ->map(fn (VoucherLine $line) => [$line->account_code, $line->budget_line_key, $line->debit_orig, $line->credit_orig])->all();

    expect($voucher->type)->toBe(VoucherType::Payment)
        ->and($voucher->status)->toBe(VoucherStatus::PendingApproval)
        ->and($voucher->request_id)->toBe($purchase->request_id)
        ->and($lines)->toBe([
            ['5405', 'F2F|Maintenance', '480.00', '0.00'],
            ['5405', 'F2F|Maintenance', '95.00', '0.00'],
            ['5405', 'F2F|Maintenance', '25.00', '0.00'],
            ['1111', null, '0.00', '600.00'],
        ])
        ->and($purchase->refresh()->stage)->toBe(Purchase::PAID)
        ->and($purchase->voucher_id)->toBe($voucher->id);

    // A rejected payment puts the file back to "received", to be paid again.
    app(VoucherApprovals::class)->reject(Voucher::query()->findOrFail($voucher->id), $fatima, 'Wrong safe');

    expect($purchase->refresh()->stage)->toBe(Purchase::RECEIVED)
        ->and($purchase->voucher_id)->toBeNull();
});

it('pays an invoice up to 10 % above the order with its reason, the difference on the first item\'s budget line, and refuses more', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $files = app(PurchaseFiles::class);
    $purchase = puOrdered($ann, puUser(RoleId::ProgramManager, 'Paula'), puUser(RoleId::FinancialManager, 'Fatima'));
    $received = $purchase->items()->get()->mapWithKeys(fn ($item) => [$item->id => ['received_quantity' => (string) $item->quantity, 'condition' => 'Good']])->all();

    expect(fn () => $files->receive($purchase->refresh(), ['received_on' => '2026-11-26', 'invoice_number' => 'F-78', 'invoice_amount' => '661', 'accepted' => true, 'difference_reason' => 'Prices went up'], $received))
        ->toThrow(EntryException::class);

    $files->receive($purchase->refresh(), ['received_on' => '2026-11-26', 'invoice_number' => 'F-78', 'invoice_amount' => '650', 'accepted' => true, 'difference_reason' => 'Prices went up'], $received);
    expect($purchase->refresh()->invoice_difference_reason)->toBe('Prices went up');

    $voucher = app(PurchasePayments::class)->pay($ann, $purchase->refresh(), ['method' => 'cash', 'date' => '2026-11-26', 'account' => '1111', 'center' => 'Science Zone Aleppo'], []);
    $lines = VoucherLine::query()->where('voucher_id', $voucher->id)->orderBy('line_no')->get()
        ->map(fn (VoucherLine $line) => [$line->account_code, $line->budget_line_key, $line->debit_orig, $line->credit_orig])->all();

    expect($lines)->toBe([
        ['5405', 'F2F|Maintenance', '480.00', '0.00'],
        ['5405', 'F2F|Maintenance', '95.00', '0.00'],
        ['5405', 'F2F|Maintenance', '25.00', '0.00'],
        ['5405', 'F2F|Maintenance', '50.00', '0.00'],
        ['1111', null, '0.00', '650.00'],
    ]);
});

it('takes a cheaper invoice off the largest line', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $files = app(PurchaseFiles::class);
    $purchase = puOrdered($ann, puUser(RoleId::ProgramManager, 'Paula'), puUser(RoleId::FinancialManager, 'Fatima'));
    $received = $purchase->items()->get()->mapWithKeys(fn ($item) => [$item->id => ['received_quantity' => (string) $item->quantity, 'condition' => 'Good']])->all();
    $files->receive($purchase->refresh(), ['received_on' => '2026-11-26', 'invoice_number' => 'F-79', 'invoice_amount' => '580', 'accepted' => true, 'difference_reason' => 'Discount'], $received);

    expect(array_column(app(PurchasePayments::class)->lines($purchase->refresh()), 'amount'))->toBe(['460.00', '95.00', '25.00']);
});

it('asks three quotes above 2,000 USD and the General Manager after the Program Manager and the Financial Manager', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $files = app(PurchaseFiles::class);
    $purchase = puPurchase($ann, '2000');

    expect($files->quotesNeeded($purchase->refresh()))->toBe(3);

    puQuote($ann, $purchase, 'A', ['50', '2000']);
    puQuote($ann, $purchase, 'B', ['50', '2100']);
    expect(fn () => $files->submitOrder($purchase->refresh(), $purchase->quotes()->first()->id, 'Lowest', ''))->toThrow(EntryException::class);

    puQuote($ann, $purchase, 'C', ['55', '2050']);
    $files->submitOrder($purchase->refresh(), $purchase->quotes()->first()->id, 'Lowest', '');
    $files->approve(puUser(RoleId::ProgramManager, 'Paula'), $purchase->refresh());
    $files->approve(puUser(RoleId::FinancialManager, 'Fatima'), $purchase->refresh());

    expect($purchase->refresh()->stage)->toBe(Purchase::SUBMITTED)
        ->and($files->nextRole($purchase))->toBe(RoleId::GeneralManager);

    $files->approve(puUser(RoleId::GeneralManager, 'Gabriel'), $purchase);
    expect($purchase->refresh()->stage)->toBe(Purchase::ORDERED)
        ->and(LedgerRequest::query()->findOrFail($purchase->request_id)->approvals()->count())->toBe(3);
});

it('opens a purchase only for a project, with lines on its budget lines', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');

    expect(fn () => app(PurchaseFiles::class)->create($ann, ['project' => 'NOPE', 'kind' => 'goods', 'title' => 'Paint', 'currency' => 'USD'], [
        ['budget_line' => 'F2F|Maintenance', 'description' => 'Paint', 'quantity' => '1', 'estimated_price' => '5'],
    ]))->toThrow(EntryException::class);

    expect(fn () => app(PurchaseFiles::class)->create($ann, ['project' => 'F2F', 'kind' => 'goods', 'title' => 'Paint', 'currency' => 'USD'], [
        ['budget_line' => 'SZ|Nothing', 'description' => 'Paint', 'quantity' => '1', 'estimated_price' => '5'],
    ]))->toThrow(EntryException::class);

    expect(Purchase::query()->count())->toBe(0);
});

it('shows the purchase files screen and prints its forms', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $purchase = puPurchase($ann);
    puQuote($ann, $purchase, 'Al Amal', ['48', '95']);

    Livewire::actingAs($ann)->withQueryParams(['file' => (string) $purchase->id])->test(Purchases::class)
        ->assertSee('Paint and brushes')
        ->assertSeeHtml('data-test="comparison"')
        ->assertSeeHtml('data-test="print-cba"');

    foreach (['pr', 'rfq', 'cba'] as $form) {
        $this->actingAs($ann)->get(route('operations.purchases.print', ['purchase' => $purchase->id, 'form' => $form]))
            ->assertOk()->assertSee('Paint');
    }

    $this->actingAs(puUser(RoleId::Employee, 'Emp'))->get(route('operations.purchases'))->assertForbidden();
});

it('signs the purchase order on its approval, and again only when it is approved again', function () {
    (require database_path('migrations/2026_12_18_090000_create_signature_tables.php'))->up();
    (require database_path('migrations/2026_12_22_090000_bind_signatures_to_their_papers.php'))->up();
    $ann = puUser(RoleId::Accountant, 'Ann');
    $fatima = puUser(RoleId::FinancialManager, 'Fatima');
    $paula = puUser(RoleId::ProgramManager, 'Paula');
    $signatures = app(Signatures::class);
    $signatures->setUp($fatima, 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nsigned"), '2468', '2468');
    $files = app(PurchaseFiles::class);
    $purchase = puPurchase($ann);
    puQuote($ann, $purchase, 'Al Nour', ['55', '90']);
    puQuote($ann, $purchase, 'Al Amal', ['48', '95']);
    $files->submitOrder($purchase->refresh(), $purchase->quotes()->where('supplier', 'Al Amal')->sole()->id, 'Lowest price', '25');
    $files->approve($paula, $purchase->refresh());

    Livewire::actingAs($fatima)->withQueryParams(['file' => (string) $purchase->id])->test(Purchases::class)
        ->assertSeeHtml('data-test="approve-sign-pin"')
        ->call('approve')
        ->assertSet('problems', [__('signatures.problem.wrong_pin')])
        ->set('signPin', '2468')->call('approve')
        ->assertSet('problems', [])
        ->assertSeeHtml('data-test="signed-approved_4"');

    $this->actingAs($ann)->get(route('operations.purchases.print', ['purchase' => $purchase->id, 'form' => 'po']))
        ->assertOk()->assertSeeHtml('data-test="print-signed-approved_4"');

    // What is received later is not part of what was signed; the prices are.
    $purchase->refresh()->update(['invoice_number' => 'F-77', 'receipt_remarks' => 'All good']);
    expect($signatures->forDocument('purchase', (string) $purchase->id))->toHaveKey('approved_4');
    $purchase->update(['other_charges' => '30']);
    expect($signatures->forDocument('purchase', (string) $purchase->id))->toBe([]);
});

it('finds a purchase file from the search, by number or supplier', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $purchase = puPurchase($ann);
    puQuote($ann, $purchase, 'Al Amal', ['48', '95']);
    $search = app(GlobalSearch::class);

    expect(collect($search->search($ann, $purchase->number('PO'))['purchases'] ?? [])->pluck('label')->all())->toBe([$purchase->number('PR').' · Paint and brushes'])
        ->and($search->search($ann, 'Al Amal')['purchases'] ?? [])->toHaveCount(1);
});

it('says why a payment file is refused and empties the choice, so the next good file is taken', function () {
    $ann = puUser(RoleId::Accountant, 'Ann');
    $purchase = puOrdered($ann, puUser(RoleId::ProgramManager, 'Paula'), puUser(RoleId::FinancialManager, 'Fatima'));
    $received = $purchase->items()->get()->mapWithKeys(fn ($item) => [$item->id => ['received_quantity' => (string) $item->quantity, 'condition' => 'Good']])->all();
    app(PurchaseFiles::class)->receive($purchase->refresh(), ['received_on' => '2026-11-26', 'invoice_number' => 'F-77', 'invoice_amount' => '600', 'accepted' => true], $received);

    Livewire::actingAs($ann)->withQueryParams(['file' => (string) $purchase->id])->test(Purchases::class)
        ->set('payFiles', [UploadedFile::fake()->create('script.exe', 10)])
        ->call('payFile')
        ->assertHasErrors('payFiles.0')
        ->assertSet('payFiles', [])
        ->assertSee(__('ledger.builder.files_type'))
        ->set('payFiles', array_map(fn (int $n): UploadedFile => UploadedFile::fake()->create("bill-{$n}.pdf", 10, 'application/pdf'), range(1, 11)))
        ->call('payFile')
        ->assertHasErrors('payFiles')
        ->assertSee(__('ledger.builder.files_count'))
        ->set('payFiles', [UploadedFile::fake()->create('receipt.jpg', 50, 'image/jpeg')])
        ->call('payFile')
        ->assertHasNoErrors()
        ->assertCount('payFiles', 1);

    expect($purchase->refresh()->voucher_id)->toBeNull();
});
