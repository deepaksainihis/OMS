<?php

use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\InvoiceController;
use App\Http\Middleware\EnsureTenantAccess;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/business');

// Business-portal file downloads (same guard + tenant/subscription checks as the portal).
Route::middleware(['web', 'auth:web', ResolveTenant::class, EnsureTenantAccess::class])->group(function () {
    Route::get('/business/app/download', AppDownloadController::class)->name('business.app.download');
    Route::get('/business/orders/{order}/invoice', InvoiceController::class)->whereNumber('order')->name('business.orders.invoice');
});
