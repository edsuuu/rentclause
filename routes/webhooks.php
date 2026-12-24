<?php

declare(strict_types=1);

use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/pagamentos', WebhookController::class)->middleware('throttle:webhooks')->name('webhooks.payments');

Route::middleware('web')->prefix('simulador')->name('simulator.')->group(function (): void {
    Route::get('/{providerPaymentId}', [SimulatorController::class, 'show'])->name('show');
    Route::post('/{providerPaymentId}/pagar', [SimulatorController::class, 'pay'])->name('pay');
});
