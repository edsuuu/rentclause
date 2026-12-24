<?php

declare(strict_types=1);

use App\Http\Api\V1\AuthController;
use App\Http\Api\V1\ChargeController;
use App\Http\Api\V1\DeviceController;
use App\Http\Api\V1\LeaseController;
use App\Http\Api\V1\MeController;
use App\Http\Api\V1\ReceiptController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function (): void {
    Route::post('/auth/token', [AuthController::class, 'store'])->middleware('throttle:api-login')->name('auth.token');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::get('/me', MeController::class)->name('me');
        Route::get('/tenant/next-charge', [ChargeController::class, 'next'])->name('tenant.next-charge');

        Route::prefix('devices')->name('devices.')->group(function (): void {
            Route::get('/', [DeviceController::class, 'index'])->name('index');
            Route::delete('/{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('destroy');
        });

        Route::prefix('charges')->name('charges.')->group(function (): void {
            Route::get('/', [ChargeController::class, 'index'])->name('index');
            Route::get('/{charge}', [ChargeController::class, 'show'])->can('view', 'charge')->name('show');
            Route::post('/{charge}/payment', [ChargeController::class, 'pay'])->can('pay', 'charge')->name('payment');
        });

        Route::prefix('receipts')->name('receipts.')->group(function (): void {
            Route::get('/', [ReceiptController::class, 'index'])->name('index');
            Route::get('/{receipt}/pdf', [DocumentController::class, 'receipt'])->can('view', 'receipt')->name('pdf');
        });

        Route::prefix('leases')->name('leases.')->group(function (): void {
            Route::get('/', [LeaseController::class, 'index'])->name('index');
            Route::get('/{lease}', [LeaseController::class, 'show'])->can('view', 'lease')->name('show');
            Route::get('/{lease}/pdf', [LeaseController::class, 'pdf'])->can('view', 'lease')->name('pdf');
            Route::post('/{lease}/versions/{number}/signatures', [LeaseController::class, 'sign'])
                ->whereNumber('number')
                ->can('view', 'lease')
                ->name('versions.signatures.store');
        });
    });
});
