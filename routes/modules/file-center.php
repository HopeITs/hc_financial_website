<?php

use App\Http\Controllers\FileCenterDownloadController;
use App\Livewire\FileCenterScreen;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| File center (finance request of 2026-12-22)
|--------------------------------------------------------------------------
|
| Module routes load after routes/web.php, so the page takes the place of the
| placeholder that web.php registers for the `filecenter` screen (same address
| and name as config/navigation.php).
|
*/

Route::middleware('auth')->group(function () {
    Route::get('operations/files', FileCenterScreen::class)
        ->defaults('screen', 'filecenter')
        ->middleware('access:filecenter')
        ->name('operations.files');

    Route::get('operations/files/download', FileCenterDownloadController::class)
        ->defaults('screen', 'filecenter')
        ->middleware(['access:filecenter', 'throttle:20,1'])
        ->name('operations.files.download');
});
