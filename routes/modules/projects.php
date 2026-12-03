<?php

use App\Livewire\ProjectsScreen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Projects, in the settings (finance request of 2026-12-03)
|--------------------------------------------------------------------------
|
| Every project, in use or stopped: a project money never passed through is
| deleted with what was set up for it; any project can be stopped, which
| takes it out of every list a project is chosen from.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('settings/projects', ProjectsScreen::class)
        ->defaults('screen', 'projects')
        ->middleware('access:projects')
        ->name('settings.projects');
});
