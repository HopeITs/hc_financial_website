<?php

use App\Enums\RoleId;
use App\Enums\VoucherType;
use App\Livewire\OpeningBalances as OpeningScreen;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Ledger\NetAssets;
use App\Services\Ledger\OpeningBalances;
use App\Services\Ledger\PostVoucher;
use App\Support\Navigation;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    createFinanceSchema();
    createLegacyHomeSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (new ChartOfAccountsSeeder)->run();

    // The seeder keeps only the chart, so Aleppo's owners are made here.
    $owner = fn (string $code, string $restriction, bool $general = false) => [
        'code' => $code, 'name' => $code, 'donor' => $general ? null : 'Donor', 'restriction' => $restriction, 'city' => 'Aleppo',
        'donor_currency' => 'USD', 'donor_rate' => 1, 'is_general_account' => $general, 'created_at' => now(), 'updated_at' => now(),
    ];
    DB::table('gl_projects')->insert([
        $owner('GEN-ALP-USD', 'Without donor restrictions', true),
        $owner('GEN-ALP-SYP', 'Without donor restrictions', true),
        $owner('F2F', NetAssets::RESTRICTED),
        $owner('ODD', ''),
    ]);
});

/**
 * Aleppo's opening, one entry between two accounts per row: 5,000 USD and 15M pounds (1,000 USD) of the general fund,
 * 1,000 USD of F2F's funding, and 200 USD F2F owes a supplier.
 */
function aleppoRows(array $extra = []): array
{
    return [
        ['debit' => '1111', 'credit' => '3101', 'project' => 'GEN-ALP-USD', 'amount' => '5,000', 'rate' => ''],
        ['debit' => '1112', 'credit' => '3101', 'project' => 'GEN-ALP-SYP', 'amount' => '15000000', 'rate' => '15000'],
        ['debit' => '1111', 'credit' => '3201', 'project' => 'F2F', 'amount' => '1000', 'rate' => ''],
        ['debit' => '3201', 'credit' => '2101', 'project' => 'F2F', 'amount' => '200', 'rate' => '', 'contact' => 'Supplier'],
        ...$extra,
    ];
}

it('writes each row as an entry between its two accounts, so the voucher balances', function () {
    $built = app(OpeningBalances::class)->build('Aleppo', '2026-01-01', aleppoRows(), 7);

    expect($built->problems)->toBe([])
        ->and($built->draft->type)->toBe(VoucherType::Opening)
        ->and($built->draft->lines)->toHaveCount(8)
        ->and($built->netAssets)->toBe(['unrestricted' => '6000.00', 'restricted' => '800.00', 'unknown' => '0.00'])
        ->and(app(PostVoucher::class)->check($built->draft))->toBe([]);

    $netLines = collect($built->draft->lines)->filter(fn ($line) => str_starts_with($line->accountCode, '3'))
        ->map(fn ($line) => [$line->accountCode, $line->projectCode, $line->debitUsd, $line->creditUsd])->values()->all();
    // The other side of each line is a zero, written as one.
    expect($netLines)->toBe([
        ['3101', 'GEN-ALP-USD', '0.00', '5000.00'],
        ['3101', 'GEN-ALP-SYP', '0.00', '1000.00'],
        ['3201', 'F2F', '0.00', '1000.00'],
        ['3201', 'F2F', '200.00', '0.00'],
    ]);

    $voucher = app(PostVoucher::class)->post($built->draft);
    DB::table('gl_vouchers')->where('id', $voucher->id)->update(['status' => 'approved']);

    expect($voucher->id)->toBe('OPN-2026-0001')
        ->and(app(NetAssets::class)->asAt())->toBe(['total' => '6800.00', 'restricted' => '800.00', 'unrestricted' => '6000.00']);
});

it('opens cash against the transfer account with no project, and the donors\' funding against a transfer account with its project', function () {
    $built = app(OpeningBalances::class)->build('Aleppo', '2026-01-01', [
        ['debit' => '1111', 'credit' => '1161', 'project' => '', 'amount' => '3000', 'contact' => 'Transfer office'],
        ['debit' => '1161', 'credit' => '3201', 'project' => 'F2F', 'amount' => '2000', 'contact' => 'Transfer office'],
        ['debit' => '1171', 'credit' => '3101', 'project' => '', 'amount' => '500'],
    ], 7);

    expect($built->problems)->toBe([])
        ->and(app(PostVoucher::class)->check($built->draft))->toBe([]);

    $lines = collect($built->draft->lines)->map(fn ($line) => [$line->accountCode, $line->projectCode])->all();
    expect($lines)->toBe([
        ['1111', null], ['1161', null],
        ['1161', 'F2F'], ['3201', 'F2F'],
        ['1171', 'GEN-ALP-SYP'], ['3101', 'GEN-ALP-SYP'],
    ]);
});

it('offers the cities of the list and of the chart even with no general account, and takes the month\'s rate when none is typed', function () {
    DB::table('gl_cities')->insert(['name' => 'Daraa', 'name_ar' => 'درعا', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('gl_projects')->where('is_general_account', true)->update(['city' => null]);
    DB::table('gl_monthly_rates')->insert(['currency' => 'SYP', 'month' => '2026-01', 'rate' => '15000', 'set_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $openings = app(OpeningBalances::class);

    expect($openings->cities())->toHaveKeys(['Aleppo', 'Daraa'])
        ->and($openings->accounts('Daraa')->pluck('code')->all())->toContain('3101', '3201')->not->toContain('3901')
        ->and($openings->build('Aleppo', '2026-01-01', [['debit' => '1112', 'credit' => '3101', 'project' => 'GEN-ALP-SYP', 'amount' => '15000000', 'rate' => '']], 7)->problems)->toBe([]);
});

it('opens a city once', function () {
    $first = app(OpeningBalances::class)->build('Aleppo', '2026-01-01', aleppoRows(), 7);
    $voucher = app(PostVoucher::class)->post($first->draft);

    expect(app(OpeningBalances::class)->existing('Aleppo')?->id)->toBe($voucher->id)
        ->and(app(OpeningBalances::class)->build('Aleppo', '2026-01-02', aleppoRows(), 7)->problems)
        ->toBe([__('ledger.opening.already', ['city' => 'Aleppo', 'voucher' => $voucher->id])]);
});

it('refuses the general fund with no project when there is no general account', function () {
    DB::table('gl_projects')->where('is_general_account', true)->delete();

    expect(app(OpeningBalances::class)->build('Aleppo', '2026-01-01', [['debit' => '1111', 'credit' => '3101', 'project' => '', 'amount' => '3000']], 7)->problems)
        ->toBe([__('ledger.opening.no_general_account', ['city' => 'Aleppo'])]);
});

it('says what is wrong with a line', function () {
    $built = app(OpeningBalances::class)->build('Aleppo', '2026-01-01', [
        ['debit' => '1112', 'credit' => '3101', 'project' => 'GEN-ALP-SYP', 'amount' => '1000', 'rate' => ''],
        ['debit' => '5501', 'credit' => '3101', 'project' => '', 'amount' => '10'],
        ['debit' => '1111', 'credit' => '2101', 'project' => '', 'amount' => '10'],
        ['debit' => '1111', 'credit' => '1161', 'project' => '', 'amount' => '0'],
        ['debit' => '1111', 'credit' => '1111', 'project' => '', 'amount' => '10'],
        ['debit' => '1112', 'credit' => '1111', 'project' => '', 'amount' => '10'],
        ['debit' => '1111', 'credit' => '3201', 'project' => 'ODD', 'amount' => '10'],
        ['debit' => '1111', 'credit' => '3101', 'project' => 'F2F', 'amount' => '10'],
        ['debit' => '1111', 'credit' => '1161', 'project' => 'NOPE', 'amount' => '10'],
    ], 7);

    expect($built->problems)->toBe([
        __('ledger.opening.bad_rate', ['line' => 1, 'currency' => 'SYP']),
        __('ledger.opening.bad_account', ['line' => 2, 'account' => '5501']),
        __('ledger.opening.project_needed', ['line' => 3]),
        __('ledger.opening.bad_amount', ['line' => 4]),
        __('ledger.opening.same_account', ['line' => 5]),
        __('ledger.opening.two_currencies', ['line' => 6, 'debit' => '1112', 'credit' => '1111']),
        __('ledger.opening.restricted_needs_project', ['line' => 7]),
        __('ledger.opening.general_fund_restricted', ['line' => 8, 'project' => 'F2F']),
        __('ledger.opening.bad_project', ['line' => 9]),
    ]);
});

it('lets Head Office save the opening voucher from the screen, and keeps the cashier out', function () {
    $head = User::query()->findOrFail(createFinanceUser('Hadi', 'secret pass', RoleId::HeadOffice->name, RoleId::HeadOffice->value));
    // The accountant prepares the opening balances too (finance decision of 2026-12-13); the cashier does not.
    $cashier = User::query()->findOrFail(createFinanceUser('Carl', 'secret pass', RoleId::Cashier->name, RoleId::Cashier->value));

    $this->actingAs($head)->get(route(Navigation::routeName('opening')))->assertOk()->assertSeeHtml('data-test="opening-rows"');
    $this->actingAs($cashier)->get(route(Navigation::routeName('opening')))->assertForbidden();

    Livewire::actingAs($head)->test(OpeningScreen::class)
        ->assertSet('city', 'Aleppo')
        ->set('date', '2026-01-01')
        ->set('rows', aleppoRows())
        ->assertSeeHtml('data-test="opening-lines"')
        ->assertSeeHtml('data-test="ready"')
        ->call('save')
        ->assertSet('failures', [])
        ->assertRedirect(route('entries.vouchers', ['voucher' => 'OPN-2026-0001']));

    expect(Voucher::query()->where('type', 'OPN')->count())->toBe(1);

    Livewire::actingAs($head)->test(OpeningScreen::class)->assertSeeHtml('data-test="opening-exists"');
});
