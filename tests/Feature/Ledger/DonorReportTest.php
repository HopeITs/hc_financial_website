<?php

use App\Enums\FundSource;
use App\Enums\RoleId;
use App\Enums\VoucherType;
use App\Models\GlProject;
use App\Models\User;
use App\Services\Ledger\DonorFinancialReports;
use App\Services\Ledger\LineDraft;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createFinanceSchema();
    createLegacyHomeSchema();
    (require database_path('migrations/2026_10_24_110000_add_request_and_transfer_columns_to_gl_vouchers.php'))->up();
    (require database_path('migrations/2026_10_25_090000_add_contract_dates_to_gl_projects.php'))->up();
    (new ChartOfAccountsSeeder)->run();

    // A euro donor's project with a euro budget line and a dollar one.
    DB::table('gl_projects')->insert([
        'code' => 'F2F', 'name' => 'Family to Family', 'donor' => 'Caritas', 'restriction' => 'With donor restrictions', 'city' => 'Aleppo',
        'donor_currency' => 'EUR', 'donor_rate' => 1.15, 'is_general_account' => false, 'contract_number' => 'CP-7',
        'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('gl_budget_lines')->insert([
        ['key' => 'F2F|Bank charges', 'project_code' => 'F2F', 'donor' => 'Caritas', 'name' => 'Bank charges', 'account_code' => '5501', 'budget' => 1000, 'currency' => 'EUR', 'created_at' => now(), 'updated_at' => now()],
        ['key' => 'F2F|Training', 'project_code' => 'F2F', 'donor' => 'Caritas', 'name' => 'Training', 'account_code' => '5501', 'budget' => 400, 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // The donor sent 1,000 EUR through the transfer company, which became 1,150 USD; 200 EUR (230 USD) went on bank charges and 100 USD on training.
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-02-01'), 'type' => VoucherType::Receipt, 'description' => 'First tranche'], [
        new LineDraft('1161', 'USD', debit: 1150, projectCode: 'F2F', fundSource: FundSource::DonorGrant, contact: 'Hawala office', donorCurrency: 'EUR', debitDonor: 1000, eurAmount: 1000, eurRate: 1.15),
        new LineDraft('4001', 'USD', credit: 1150, projectCode: 'F2F', donorCurrency: 'EUR', creditDonor: 1000),
    ]);
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-03-01'), 'type' => VoucherType::Payment], [
        new LineDraft('5501', 'USD', debit: 230, projectCode: 'F2F', budgetLineKey: 'F2F|Bank charges', donorCurrency: 'EUR', debitDonor: 200),
        new LineDraft('1111', 'USD', credit: 230, projectCode: 'F2F', fundSource: FundSource::DonorGrant, donorCurrency: 'EUR', creditDonor: 200),
    ]);
    ledgerApprovedVoucher(['date' => CarbonImmutable::parse('2026-03-02'), 'type' => VoucherType::Payment], [
        new LineDraft('5501', 'USD', debit: 100, projectCode: 'F2F', budgetLineKey: 'F2F|Training', donorCurrency: 'EUR', debitDonor: 86.96),
        new LineDraft('1111', 'USD', credit: 100, projectCode: 'F2F', fundSource: FundSource::DonorGrant, donorCurrency: 'EUR', creditDonor: 86.96),
    ]);
});

/*
 * The old donor report's figures, read from the one donor report left (finance clean-up of 2026-12-18): the donor's
 * financial reports over the whole funding period give the same numbers.
 */
function dfWhole(): array
{
    return [GlProject::query()->findOrFail('F2F'), CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31')];
}

it('sets each budget line against its spending in its own currency, with the dollars beside it', function () {
    $report = app(DonorFinancialReports::class)->budgetVsActual(...dfWhole());

    expect(collect($report['lines'])->map(fn ($line) => [$line['key'], $line['currency'], $line['budget'], $line['to_date'], $line['remaining'], $line['percent'], $line['period_usd']])->all())
        ->toBe([
            ['F2F|Bank charges', 'EUR', '1000.00', '200.00', '800.00', '20.0', '230.00'],
            ['F2F|Training', 'USD', '400.00', '100.00', '300.00', '25.0', '100.00'],
        ])
        ->and($report['totals']['EUR'])->toMatchArray(['budget' => '1000.00', 'to_date' => '200.00', 'remaining' => '800.00', 'percent' => '20.0'])
        ->and($report['totals']['USD'])->toMatchArray(['budget' => '400.00', 'to_date' => '100.00', 'remaining' => '300.00', 'percent' => '25.0'])
        ->and($report['period_usd'])->toBe('330.00');
});

it('shows what the donor sent in its currency with the euros sent, the real rate, and what is not spent yet', function () {
    $funds = app(DonorFinancialReports::class)->funds(...dfWhole());

    expect($funds['receipts'])->toHaveCount(1)
        ->and($funds['receipts'][0])->toMatchArray(['voucher' => 'CRV-2026-0001', 'description' => 'First tranche', 'donor' => '1000.00', 'usd' => '1150.00', 'eur' => '1000.00', 'eur_rate' => '1.150000'])
        ->and($funds['received'])->toBe(['donor' => '1000.00', 'usd' => '1150.00'])
        ->and($funds['rate'])->toBe('1.150000')
        ->and($funds['closing'])->toBe(['donor' => '713.04', 'usd' => '820.00']);
});

it('leads the old donor report to the donor\'s financial reports on the same project', function () {
    $accountant = User::query()->findOrFail(createFinanceUser('Ann', 'secret pass', RoleId::Accountant->name, RoleId::Accountant->value));

    $this->actingAs($accountant)->get(route(Navigation::routeName('rdonor'), ['project' => 'F2F']))
        ->assertRedirect(route(Navigation::routeName('rdonorfin'), ['project' => 'F2F']));
});

it('says when the funding period has ended', function () {
    DB::table('gl_projects')->where('code', 'F2F')->update(['end_date' => '2099-12-31']);
    expect(app(DonorFinancialReports::class)->info(...dfWhole())['ended'])->toBeFalse();

    DB::table('gl_projects')->where('code', 'F2F')->update(['end_date' => '2026-01-31']);

    expect(app(DonorFinancialReports::class)->info(...dfWhole())['ended'])->toBeTrue();
});
