<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('locador')->name('landlord.')->group(function (): void {
        Route::view('/', 'landlord.dashboard')->name('dashboard');
        Route::view('/recibos', 'landlord.receipts')->name('receipts');
        Route::view('/contratos/novo', 'landlord.leases.create')->name('leases.create');
        Route::view('/contratos/{lease}', 'landlord.leases.show')->can('viewAsLandlord', 'lease')->name('leases.show');
        Route::view('/contratos/{lease}/editar', 'landlord.leases.edit')->can('update', 'lease')->name('leases.edit');
    });

    Route::prefix('locatario')->name('tenant.')->group(function (): void {
        Route::view('/', 'tenant.dashboard')->name('dashboard');
        Route::view('/recibos', 'tenant.receipts')->name('receipts');
        Route::view('/contratos/{lease}', 'tenant.leases.show')->can('viewAsTenant', 'lease')->name('leases.show');
    });

    Route::get('/recibos/{receipt}/pdf', [DocumentController::class, 'receipt'])->can('view', 'receipt')->name('receipts.pdf');
    Route::get('/documentos/{document}', [DocumentController::class, 'show'])->can('view', 'document')->name('documents.show');
});
