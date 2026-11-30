<?php

use App\Livewire\ProgramsScreen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Programs, in the settings (finance request of 2026-11-30)
|--------------------------------------------------------------------------
|
| The list of programs with the projects filed under each; a program no
| project is linked to can be deleted.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('settings/programs', ProgramsScreen::class)
        ->defaults('screen', 'programs')
        ->middleware('access:programs')
        ->name('settings.programs');
});
