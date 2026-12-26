<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PropertyPhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('convite')->name('invitations.')->group(function (): void {
    Route::get('/{token}', [InvitationController::class, 'show'])->name('show');
    Route::post('/{token}', [InvitationController::class, 'accept'])->middleware('auth')->name('accept');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('locador')->name('landlord.')->group(function (): void {
        Route::view('/', 'landlord.dashboard')->name('dashboard');
        Route::view('/recibos', 'landlord.receipts')->name('receipts');

        Route::prefix('imoveis')->name('properties.')->group(function (): void {
            Route::view('/', 'landlord.properties.index')->name('index');
            Route::view('/novo', 'landlord.properties.create')->name('create');
            Route::view('/{property}', 'landlord.properties.show')->can('manage', 'property')->name('show');
            Route::view('/{property}/editar', 'landlord.properties.edit')->can('manage', 'property')->name('edit');
            Route::get('/{property}/fotos/{photo}', PropertyPhotoController::class)->can('manage', 'property')->whereNumber('photo')->name('photo');
        });

        Route::prefix('contratos')->name('leases.')->group(function (): void {
            Route::view('/', 'landlord.leases.index')->name('index');
            Route::view('/novo', 'landlord.leases.create')->name('create');
            Route::view('/convites/{invitation}', 'landlord.leases.invitation')->can('update', 'invitation')->name('invitation');
            Route::view('/{lease}', 'landlord.leases.show')->can('viewAsLandlord', 'lease')->name('show');
            Route::view('/{lease}/editar', 'landlord.leases.edit')->can('update', 'lease')->name('edit');
            Route::view('/{lease}/versoes/{number}', 'landlord.leases.show')->can('viewAsLandlord', 'lease')->whereNumber('number')->name('version');
            Route::view('/{lease}/aditivo', 'landlord.leases.addendum')->can('manageActive', 'lease')->name('addendum');
            Route::view('/{lease}/reajuste', 'landlord.leases.adjust')->can('manageActive', 'lease')->name('adjust');
            Route::view('/{lease}/encerrar', 'landlord.leases.end')->can('manageActive', 'lease')->name('end');
            Route::view('/{lease}/acerto', 'landlord.leases.settlement')->can('settle', 'lease')->name('settlement');
        });

        // Rotas com nome já combinado, à espera da tela.
        Route::view('/cobrancas', 'landlord.charges')->name('charges');
        Route::view('/vistorias', 'landlord.inspections')->name('inspections');
        Route::view('/chamados', 'landlord.maintenance')->name('maintenance');
        Route::view('/administradores', 'landlord.managers')->name('managers');
        Route::view('/conta', 'landlord.account')->name('account');
    });

    Route::prefix('locatario')->name('tenant.')->group(function (): void {
        Route::view('/', 'tenant.dashboard')->name('dashboard');
        Route::view('/recibos', 'tenant.receipts')->name('receipts');
        Route::view('/contratos', 'tenant.leases.index')->name('leases.index');
        Route::view('/contratos/{lease}', 'tenant.leases.show')->can('viewAsTenant', 'lease')->name('leases.show');
        Route::view('/contratos/{lease}/versoes/{number}', 'tenant.leases.show')->can('viewAsTenant', 'lease')->whereNumber('number')->name('leases.version');
        Route::view('/contratos/{lease}/acerto', 'tenant.leases.settlement')->can('answerSettlement', 'lease')->name('leases.settlement');
        Route::view('/saida', 'tenant.exit')->name('exit');

        Route::view('/cobrancas', 'tenant.charges')->name('charges');
        Route::view('/vistorias', 'tenant.inspections')->name('inspections');
        Route::view('/chamados', 'tenant.maintenance')->name('maintenance');
        Route::view('/conta', 'tenant.account')->name('account');
    });

    Route::prefix('fiador/contratos')->name('guarantor.leases.')->group(function (): void {
        Route::view('/', 'guarantor.leases.index')->name('index');
        Route::view('/{lease}', 'guarantor.leases.show')->can('viewAsGuarantor', 'lease')->name('show');
        Route::view('/{lease}/versoes/{number}', 'guarantor.leases.show')->can('viewAsGuarantor', 'lease')->whereNumber('number')->name('version');
    });

    Route::get('/recibos/{receipt}/pdf', [DocumentController::class, 'receipt'])->can('view', 'receipt')->name('receipts.pdf');
    Route::get('/documentos/{document}', [DocumentController::class, 'show'])->can('view', 'document')->name('documents.show');
});

if (app()->isLocal()) {
    Route::view('/design-system', 'design-system')->name('design-system');
}
