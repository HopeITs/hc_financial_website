<?php

use App\Http\Controllers\MicroFileDocumentController;
use App\Http\Controllers\MicroFilePrintController;
use App\Http\Controllers\PayrollPrintController;
use App\Http\Controllers\PurchasePrintController;
use App\Http\Controllers\PurchaseQuoteController;
use App\Http\Controllers\RequestQuoteController;
use App\Http\Controllers\SignatureCheckController;
use App\Http\Controllers\SwitchLocaleController;
use App\Http\Controllers\VoucherAttachmentController;
use App\Http\Controllers\VoucherPrintController;
use App\Livewire\ApprovalsInboxScreen;
use App\Livewire\AuditLog;
use App\Livewire\Chart;
use App\Livewire\CurrencySettings;
use App\Livewire\DailyCashCount;
use App\Livewire\DonorFinancialReport;
use App\Livewire\ExchangeRates;
use App\Livewire\FinancialStatements;
use App\Livewire\FollowUpReport;
use App\Livewire\Home;
use App\Livewire\LiquidityPosition;
use App\Livewire\InstalmentFundsScreen;
use App\Livewire\MicroProjectFiles;
use App\Livewire\MicroProjectsHome;
use App\Livewire\MicroLoans;
use App\Livewire\MonthEndScreen;
use App\Livewire\MySignature;
use App\Livewire\MyTill;
use App\Livewire\Notifications;
use App\Livewire\OpeningBalances;
use App\Livewire\OperationalReport;
use App\Livewire\OperationsHome;
use App\Livewire\PaymentVoucher;
use App\Livewire\PayrollScreen;
use App\Livewire\ProjectRevenuesScreen;
use App\Livewire\Purchases;
use App\Livewire\ReceiptVoucher;
use App\Livewire\RecurringPaymentsScreen;
use App\Livewire\ReferenceList;
use App\Livewire\ReportsHome;
use App\Livewire\Requests;
use App\Livewire\StaffAdvances;
use App\Livewire\Statement;
use App\Livewire\TreasuryTransfers;
use App\Livewire\TrialBalance;
use App\Livewire\Users;
use App\Livewire\VoucherBuilder;
use App\Livewire\VoucherImportScreen;
use App\Livewire\Vouchers;
use App\Services\MasterData\ReferenceData;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(Auth::check() ? 'home' : 'login'));

Route::post('locale', SwitchLocaleController::class)->middleware('throttle:30,1')->name('locale.update');

// Every signed-in route names its screen: `screen:<slug>` checks config/permissions.php.
Route::middleware('auth')->group(function () {
    // The home page and the reports open with a skeleton and load their figures right after (U-10).
    $defer = (bool) config('finance.defer_reports');

    Route::get('home', Home::class)->middleware('screen:home')->name('home')->defer($defer);
    // Everyone who can sign in sees their own notifications, so the page follows the home screen's permission.
    Route::get('notifications', Notifications::class)->middleware('screen:home')->name('notifications');
    // Each person's own electronic signature, and the check of a signature's printed code (finance request of 2026-12-18).
    Route::get('settings/my-signature', MySignature::class)->middleware('screen:home')->name('settings.my-signature');
    Route::get('signatures/{code}', SignatureCheckController::class)->where('code', '[A-Za-z0-9]{6,16}')->middleware('screen:home')->name('signatures.check');

    // A screen's address and route name come from its path in config/navigation.php; the `screen`
    // default is its permission slug and keeps the menu highlight working.
    $built = [];
    $screen = function (string $slug, string $component) use (&$built) {
        $built[] = $slug;

        return Route::get(Navigation::path($slug), $component)
            ->defaults('screen', $slug)
            ->middleware('screen')
            ->name(Navigation::routeName($slug));
    };

    $screen('chart', Chart::class);

    // Registered before the vouchers list so `new` is not read as a list filter.
    Route::get('entries/vouchers/new', VoucherBuilder::class)->defaults('screen', 'vouchers')->middleware('screen:vouchers,create')->name('entries.vouchers.create');
    Route::get('entries/vouchers/{voucher}/edit', VoucherBuilder::class)->defaults('screen', 'vouchers')->middleware('screen:vouchers,create')->name('entries.vouchers.edit');
    Route::get('entries/vouchers/{voucher}/print', VoucherPrintController::class)->defaults('screen', 'vouchers')->middleware('screen')->name('entries.vouchers.print');
    // A file kept with a voucher, opened in the browser (finance request of 2026-12-18).
    Route::get('entries/vouchers/{voucher}/files/{attachment}', VoucherAttachmentController::class)->whereNumber('attachment')->defaults('screen', 'vouchers')->middleware('screen')->name('entries.vouchers.file');
    $screen('vouchers', Vouchers::class);

    // The payment and receipt vouchers (finance design of 2026-11-19) take the place of Operations: the payment keeps the
    // `single` permission key, and the old addresses lead to it.
    $screen('single', PaymentVoucher::class);
    $screen('receipt', ReceiptVoucher::class);
    // The journal entry is the voucher builder opened on a journal voucher; the advances are given and settled here.
    $screen('journal', VoucherBuilder::class)->middleware('screen:vouchers,create');
    $screen('advance', StaffAdvances::class);
    Route::get('entries/single', fn () => redirect()->route(Navigation::routeName('single'), status: 301))->middleware('screen:single');
    Route::get('entries/operations', fn () => redirect()->route(Navigation::routeName('single'), status: 301))->middleware('screen:single');
    // Vouchers from Excel (finance decision of 2026-11-20) take the place of the old multi entry.
    $screen('multi', VoucherImportScreen::class);
    // Micro-project files (finance decisions of 2026-11-23): details, quotes, payment order, purchases, receipt protocol.
    $screen('microhome', MicroProjectsHome::class);
    $screen('microfiles', MicroProjectFiles::class);
    // A screen's own pages sit under its address, and their names under its route name (`micro.files.print`).
    Route::get(Navigation::path('microfiles').'/{file}/print/{form}', MicroFilePrintController::class)->whereNumber('file')->defaults('screen', 'microfiles')->middleware('screen')->name(Navigation::routeName('microfiles').'.print');
    Route::get(Navigation::path('microfiles').'/documents/{kind}/{id}', MicroFileDocumentController::class)->whereIn('kind', ['quote', 'invoice'])->whereNumber('id')->defaults('screen', 'microfiles')->middleware('screen')->name(Navigation::routeName('microfiles').'.document');
    $screen('payments', MicroLoans::class);
    $screen('loanfunds', InstalmentFundsScreen::class);

    // The old approval screen (finance clean-up of 2026-12-18): one place approves, "Waiting for my approval". The
    // `approval` slug stays the permission to approve vouchers; its old address leads to the inbox.
    $built[] = 'approval';
    Route::get(Navigation::path('approval'), fn () => redirect()->route(Navigation::routeName('inbox')))
        ->defaults('screen', 'approval')
        ->middleware('screen')
        ->name(Navigation::routeName('approval'));

    // The financial operations in one place (finance request of 2026-11-24).
    $screen('operations', OperationsHome::class);
    // Everything waiting for one's approval (finance decision of 2026-11-25).
    $screen('inbox', ApprovalsInboxScreen::class);
    // What the projects earn themselves: a day's takings and the price lists (finance request of 2026-11-24).
    $screen('revenues', ProjectRevenuesScreen::class);
    // Rent and the other recurring payments (finance decision of 2026-11-24).
    $screen('recurring', RecurringPaymentsScreen::class);
    // The monthly payroll of each project, its summary and payslips (finance request of 2026-11-24).
    $screen('payroll', PayrollScreen::class);
    Route::get(Navigation::path('payroll').'/{payroll}/print/{form}', PayrollPrintController::class)->whereNumber('payroll')->whereIn('form', PayrollPrintController::FORMS)->defaults('screen', 'payroll')->middleware('screen')->name(Navigation::routeName('payroll').'.print');
    $screen('requests', Requests::class);
    // Purchase files (finance request of 2026-11-24): the procurement cycle of an approved request, and its forms.
    $screen('purchases', Purchases::class);
    Route::get(Navigation::path('purchases').'/{purchase}/print/{form}', PurchasePrintController::class)->whereNumber('purchase')->defaults('screen', 'purchases')->middleware('screen')->name(Navigation::routeName('purchases').'.print');
    Route::get(Navigation::path('purchases').'/quotes/{quote}', PurchaseQuoteController::class)->whereNumber('quote')->defaults('screen', 'purchases')->middleware('screen')->name(Navigation::routeName('purchases').'.quote');
    Route::get(Navigation::path('requests').'/quotes/{quote}', RequestQuoteController::class)->whereNumber('quote')->defaults('screen', 'requests')->middleware('screen')->name(Navigation::routeName('requests').'.quote');

    // One treasury (finance decision of 2026-11-20): the liquidity position and the daily cash count take the place of
    // the SYP balances by general account and the tills by project owner.
    $screen('treasury', LiquidityPosition::class);
    $screen('tills', DailyCashCount::class);
    // "My till": the cashier's day in one page (role review of 2026-11-26).
    $screen('mytill', MyTill::class);
    $screen('monthend', MonthEndScreen::class);
    $screen('opening', OpeningBalances::class);
    // One treasury (finance decision of 2026-11-19): the daily rates take the place of the allocation rates per city.
    $screen('alloc', ExchangeRates::class);
    $screen('transfers', TreasuryTransfers::class);

    // Every report in one page, in three parts (finance decision of 2026-11-25).
    $screen('reports', ReportsHome::class);

    foreach (['rexp', 'rrev', 'rfixed', 'rattach'] as $report) {
        $screen($report, OperationalReport::class)->defer($defer);
    }

    $screen('tb', TrialBalance::class)->defer($defer);
    $screen('statement', Statement::class)->defer($defer);
    $screen('statements', FinancialStatements::class)->defer($defer);
    // One donor report (finance clean-up of 2026-12-18): the old one leads to the donor's financial reports, on the
    // same project.
    $built[] = 'rdonor';
    Route::get(Navigation::path('rdonor'), fn (Request $request) => redirect()->route(Navigation::routeName('rdonorfin'), array_filter(['project' => (string) $request->query('project', '')])))
        ->defaults('screen', 'rdonor')
        ->middleware('screen')
        ->name(Navigation::routeName('rdonor'));
    // The donor's financial reports of a project by period (finance request of 2026-11-26).
    $screen('rdonorfin', DonorFinancialReport::class);

    foreach (['recon', 'uncomp', 'xreserve', 'advances', 'loans'] as $report) {
        $screen($report, FollowUpReport::class)->defer($defer);
    }

    // The salary split is the payroll's third tab (finance clean-up of 2026-12-18); `salaries` stays its permission.
    $built[] = 'salaries';
    Route::get(Navigation::path('salaries'), fn () => redirect()->route(Navigation::routeName('payroll'), ['tab' => 'splits']))
        ->defaults('screen', 'salaries')
        ->middleware('screen')
        ->name(Navigation::routeName('salaries'));
    $screen('users', Users::class);
    $screen('auditlog', AuditLog::class);

    // The currencies are the ledger's own table (R4-4), edited here; the other references are read-only.
    $screen('currency', CurrencySettings::class);

    // Master data (task 38): the old program's lists are read-only references.
    // Fiscal bonds left the menu with the old entry screens (finance decision of 2026-11-19).
    foreach (array_diff(ReferenceData::SLUGS, ['currency', 'tills', 'bonds']) as $slug) {
        $screen($slug, ReferenceList::class);
    }

    // Every other screen of the navigation shows the placeholder until it is built.
    foreach (array_diff(Navigation::slugs(), $built) as $slug) {
        Route::view(Navigation::path($slug), 'pages.screen', ['screen' => $slug])
            ->defaults('screen', $slug)
            ->middleware('screen')
            ->name(Navigation::routeName($slug));
    }

    // The old `screens/<slug>` addresses (bookmarks, links in old messages) move to the readable paths.
    // An unknown slug is a 404 from routing, before the permission check.
    Route::get('screens/vouchers/new', fn () => redirect()->route('entries.vouchers.create', status: 301))->middleware('screen:vouchers,create');
    Route::get('screens/vouchers/{voucher}/print', fn (string $voucher) => redirect()->route('entries.vouchers.print', ['voucher' => $voucher], 301))->middleware('screen:vouchers');
    Route::get('screens/{screen}', fn (Request $request, string $screen) => redirect()->route(Navigation::routeName($screen), $request->query(), 301))
        ->whereIn('screen', Navigation::slugs())
        ->middleware('screen');

    // The addresses that moved under their menu group (finance clean-up of 2026-12-18), with their own pages (a print,
    // a quote) and their query, lead to the new ones.
    foreach ((array) config('navigation.moved') as $old => $slug) {
        Route::get($old.'/{rest?}', function (Request $request, ?string $rest = null) use ($slug) {
            $query = $request->getQueryString();

            return redirect('/'.Navigation::path($slug).($rest !== null ? '/'.$rest : '').($query !== null ? '?'.$query : ''), 301);
        })->where('rest', '.*')->middleware('screen:'.$slug);
    }
});

// An unknown address still runs the web middleware, so its 404 page is in the person's chosen language (U-02).
Route::fallback(fn () => abort(404));
