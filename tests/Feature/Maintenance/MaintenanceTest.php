<?php

declare(strict_types=1);

use App\Domain\MaintenanceStatus;
use App\Domain\ManagerPermission;
use App\Exceptions\MaintenanceException;
use App\Livewire\Maintenance\Show;
use App\Livewire\Tenant;
use App\Models\MaintenanceMessage;
use App\Models\MaintenanceRequest;
use App\Services\Maintenance\ManageMaintenance;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-01-02 09:00');
    $this->lease = Rental::active();
    $this->landlord = $this->lease->landlord()->firstOrFail();
    $this->tenant = $this->lease->tenant()->firstOrFail();
});

test('o locatário abre com foto, o locador responde, resolve, e o locatário reabre', function (): void {
    Livewire::actingAs($this->tenant)->test(Tenant\Maintenance\Index::class)
        ->call('open')->assertHasErrors(['title', 'body'])
        ->set('title', 'Torneira pingando')->set('body', 'Pinga dia e noite.')->set('photo', UploadedFile::fake()->image('pia.jpg', 400, 300))
        ->call('open')->assertHasNoErrors()->assertRedirect();
    $request = MaintenanceRequest::query()->sole();
    $message = $request->messages()->sole();
    $this->actingAs($this->landlord)->get(route('maintenance.photo', [$request, $message]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    Livewire::actingAs($this->landlord)->test(Show::class, ['maintenanceRequest' => $request])
        ->call('reply')->assertHasErrors('body')
        ->set('body', '<b>Vou amanhã</b>')->call('reply')->assertHasNoErrors()->assertSee('<b>Vou amanhã</b>')
        ->call('changeStatus', 'resolved')->assertSee('Resolvido')->assertSet('body', '');
    expect($request->refresh()->only(['status']))->toBe(['status' => MaintenanceStatus::Resolved])->and($request->resolved_at)->not->toBeNull();

    Livewire::actingAs($this->tenant)->test(Show::class, ['maintenanceRequest' => $request])->call('changeStatus', 'open')->assertHasNoErrors();
    expect($request->refresh()->status)->toBe(MaintenanceStatus::Open)->and($request->resolved_at)->toBeNull()
        ->and($request->messages()->count())->toBe(4);
});

test('quem marca o andamento é o locador, e repetir o estado não grava outra linha', function (): void {
    $service = app(ManageMaintenance::class);
    $request = $service->open($this->lease, $this->tenant, 'Porta', 'Não fecha.');
    Livewire::actingAs($this->tenant)->test(Show::class, ['maintenanceRequest' => $request])->call('changeStatus', 'in_progress')->assertHasErrors('status');

    $manager = Rental::user('Administrador de Teste');
    Rental::manage($this->landlord, $manager, [ManagerPermission::Maintenance]);
    $service->changeStatus($request, MaintenanceStatus::InProgress, $manager);
    $service->changeStatus($request, MaintenanceStatus::InProgress, $this->landlord);
    expect($request->messages()->whereNotNull('new_status')->count())->toBe(1);
    $this->actingAs($this->tenant)->get(route('tenant.maintenance.show', $request))->assertSee('administrador');
});

test('chamado só nasce de quem mora, com contrato ativo, e a foto recusada não deixa nada para trás', function (): void {
    $service = app(ManageMaintenance::class);
    $draft = Rental::sent(tenant: $this->tenant)->lease()->firstOrFail();
    expect(fn () => $service->open($this->lease, $this->landlord, 'Porta', 'Não fecha.'))->toThrow(MaintenanceException::class)
        ->and(fn () => $service->open($draft, $this->tenant, 'Porta', 'Não fecha.'))->toThrow(MaintenanceException::class);

    Livewire::actingAs($this->tenant)->test(Tenant\Maintenance\Index::class)
        ->set('title', 'Porta')->set('body', 'Não fecha.')->set('photo', UploadedFile::fake()->createWithContent('porta.jpg', 'não é foto'))
        ->call('open')->assertHasErrors('photo');
    expect(MaintenanceRequest::query()->count())->toBe(0)->and(MaintenanceMessage::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("maintenance/{$this->lease->id}"))->toBe([]);
});
