<?php

use App\Http\Controllers\AppDownloadController;
use App\Http\Middleware\EnsureTenantAccess;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/business');

// APK download for signed-in business users (same guard + tenant checks as the portal).
Route::get('/business/app/download', AppDownloadController::class)
    ->middleware(['web', 'auth:web', ResolveTenant::class, EnsureTenantAccess::class])
    ->name('business.app.download');
