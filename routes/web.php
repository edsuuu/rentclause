<?php

declare(strict_types=1);

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PersonalDataController;
use App\Http\Controllers\PhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('convite')->name('invitations.')->group(function (): void {
    Route::get('/{token}', [InvitationController::class, 'show'])->name('show');
    Route::post('/{token}', [InvitationController::class, 'accept'])->middleware('auth')->name('accept');
});

Route::view('/privacidade', 'privacy')->name('privacy');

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
            Route::get('/{property}/fotos/{photo}', [PhotoController::class, 'property'])->can('manage', 'property')->whereNumber('photo')->name('photo');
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

        Route::view('/cobrancas', 'landlord.charges')->name('charges');
        Route::view('/cobrancas/{charge}', 'landlord.charge')->can('viewAsLandlord', 'charge')->whereNumber('charge')->name('charges.show');
        Route::view('/recebimento', 'landlord.payment-account')->name('payment-account');
        Route::view('/vistorias', 'landlord.inspections')->name('inspections');
        Route::view('/vistorias/{inspection}', 'landlord.inspection')->can('viewAsLandlord', 'inspection')->whereNumber('inspection')->name('inspections.show');
        Route::view('/chamados', 'landlord.maintenance')->name('maintenance');
        Route::view('/chamados/{maintenanceRequest}', 'landlord.maintenance-request')->can('viewAsLandlord', 'maintenanceRequest')->whereNumber('maintenanceRequest')->name('maintenance.show');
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
        Route::view('/cobrancas/{charge}', 'tenant.charge')->can('pay', 'charge')->whereNumber('charge')->name('charges.show');
        Route::view('/vistorias', 'tenant.inspections')->name('inspections');
        Route::view('/vistorias/{inspection}', 'tenant.inspection')->can('viewAsTenant', 'inspection')->whereNumber('inspection')->name('inspections.show');
        Route::view('/chamados', 'tenant.maintenance')->name('maintenance');
        Route::view('/chamados/{maintenanceRequest}', 'tenant.maintenance-request')->can('viewAsTenant', 'maintenanceRequest')->whereNumber('maintenanceRequest')->name('maintenance.show');
        Route::view('/conta', 'tenant.account')->name('account');
    });

    Route::view('/fiador/conta', 'guarantor.account')->name('guarantor.account');
    Route::prefix('fiador/contratos')->name('guarantor.leases.')->group(function (): void {
        Route::view('/', 'guarantor.leases.index')->name('index');
        Route::view('/{lease}', 'guarantor.leases.show')->can('viewAsGuarantor', 'lease')->name('show');
        Route::view('/{lease}/versoes/{number}', 'guarantor.leases.show')->can('viewAsGuarantor', 'lease')->whereNumber('number')->name('version');
    });

    Route::get('/recibos/{receipt}/pdf', [DocumentController::class, 'receipt'])->can('view', 'receipt')->name('receipts.pdf');
    Route::get('/documentos/{document}', [DocumentController::class, 'show'])->can('view', 'document')->name('documents.show');
    Route::get('/vistorias/{inspection}/fotos/{photo}', [PhotoController::class, 'inspection'])->can('view', 'inspection')->whereNumber('photo')->name('inspections.photo');
    Route::get('/chamados/{maintenanceRequest}/fotos/{message}', [PhotoController::class, 'maintenance'])->can('view', 'maintenanceRequest')->whereNumber('message')->name('maintenance.photo');
    Route::get('/conta/meus-dados', PersonalDataController::class)->name('account.export');
});

if (app()->isLocal()) {
    Route::view('/design-system', 'design-system')->name('design-system');
}
