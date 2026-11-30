<?php

use App\Livewire\BalancesScreen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Balances, in the reports (finance request of 2026-11-30)
|--------------------------------------------------------------------------
|
| The projects' balances, the micro-loan instalments owed to each donor, the
| instalment funds, and the bank, cash and transfer accounts, in one page.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('reports/balances', BalancesScreen::class)
        ->defaults('screen', 'rbalances')
        ->middleware('access:rbalances')
        ->name('reports.balances');
});
