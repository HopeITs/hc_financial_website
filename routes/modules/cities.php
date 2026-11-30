<?php

use App\Livewire\CitiesScreen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Cities, in the settings (finance request of 2026-11-30)
|--------------------------------------------------------------------------
|
| The list of cities with what links each one; a city nothing links can be
| deleted. Takes the place of the menu's placeholder for `cities`.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('settings/cities', CitiesScreen::class)
        ->defaults('screen', 'cities')
        ->middleware('access:cities')
        ->name('settings.cities');
});
