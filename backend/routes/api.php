<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\OrderActionController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\InvoiceController;
use App\Http\Middleware\EnsureTenantAccess;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

/*
| REST API for the common Android app — /api/v1
| Tenant = the token owner's business (ResolveTenant); tenant ids sent by the
| client are never used. Blocked businesses get 403 with an error_code.
*/
Route::prefix('v1')->name('api.')->group(function () {
    Route::middleware('throttle:api-login')->group(function () {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/guest-login', [AuthController::class, 'guestLogin'])->name('auth.guest-login');
    });

    Route::get('app/version', [DashboardController::class, 'appVersion'])->name('app.version');

    Route::middleware(['auth:sanctum', ResolveTenant::class])->group(function () {
        // Available even when the business is blocked, so the app can show why.
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::middleware([EnsureTenantAccess::class, 'throttle:api'])->group(function () {
            Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

            Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
            Route::get('products', [CatalogController::class, 'products'])->name('products.index');
            Route::get('products/lookup', [CatalogController::class, 'lookup'])->name('products.lookup');
            Route::get('products/{id}', [CatalogController::class, 'show'])->whereNumber('id')->name('products.show');

            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');

            Route::post('orders/quote', [OrderController::class, 'quote'])->name('orders.quote');
            Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{id}', [OrderController::class, 'show'])->whereNumber('id')->name('orders.show');
            Route::get('orders/{order}/invoice', InvoiceController::class)->whereNumber('order')->name('orders.invoice');

            // After-sale actions (permissions enforced in the services)
            Route::post('orders/{id}/payments', [OrderActionController::class, 'pay'])->whereNumber('id')->name('orders.pay');
            Route::post('orders/{id}/returns/preview', [OrderActionController::class, 'returnPreview'])->whereNumber('id')->name('orders.returns.preview');
            Route::post('orders/{id}/returns', [OrderActionController::class, 'return'])->whereNumber('id')->name('orders.returns.store');
            Route::post('orders/{id}/cancel', [OrderActionController::class, 'cancel'])->whereNumber('id')->name('orders.cancel');
            Route::post('payments/{paymentId}/settle', [OrderActionController::class, 'settleCheque'])->whereNumber('paymentId')->name('payments.settle');
        });
    });
});
