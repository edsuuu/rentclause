<?php

declare(strict_types=1);

use App\Domain\ManagerPermission;
use App\Exceptions\ManagerException;
use App\Livewire\Landlord;
use App\Livewire\Leases;
use App\Livewire\Managers\Index;
use App\Models\PropertyManager;
use App\Notifications\ManagerInvitation;
use App\Services\Managers\ManageManagers;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

/*
 * As rotas de cada permissão estão em Security/matrix/managers.php. Aqui fica o convite, a troca e o que as listas mostram.
 */

beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    $this->withoutVite();
    BusinessClock::fix('2027-02-10 09:00');
    $this->lease = Rental::active();
    $this->landlord = $this->lease->landlord()->firstOrFail();
    $this->manager = Rental::user('Administradora de Teste');
});

test('convida pela tela, a pessoa aceita, o locador muda e tira', function (): void {
    Livewire::actingAs($this->landlord)->test(Index::class)
        ->set('email', mb_strtoupper($this->manager->email))->call('invite')->assertHasErrors('permissions')
        ->set('permissions', ['can_handle_maintenance', 'landlord_id'])->call('invite')->assertHasNoErrors();
    Notification::assertSentOnDemand(ManagerInvitation::class);
    $management = PropertyManager::query()->sole();
    expect($management->permissions())->toBe([ManagerPermission::Maintenance])->and($this->manager->managerPermissions())->toBe([]);

    Livewire::actingAs($this->manager)->test(Index::class)->assertSee('quer a sua ajuda')->call('accept', $management->id)->assertHasNoErrors();
    expect($this->manager->managerPermissions())->toBe([ManagerPermission::Maintenance]);

    $landlord = Livewire::actingAs($this->landlord)->test(Index::class)->set("granted.{$management->id}", ['can_view_finances'])->call('change', $management->id)->assertHasNoErrors();
    expect($this->manager->managerPermissions())->toBe([ManagerPermission::Finances]);

    $landlord->call('revoke', $management->id)->assertHasNoErrors()->assertSee('não tem mais acesso');
    expect($this->manager->managerPermissions())->toBe([]);
    $this->actingAs($this->manager)->get(route('landlord.charges'))->assertDontSee($this->lease->tenant()->firstOrFail()->name);
});

test('o convite só aparece para a conta daquele e-mail, confirmada', function (): void {
    $management = app(ManageManagers::class)->invite($this->landlord, $this->manager->email, [ManagerPermission::Leases]);
    $stranger = Rental::user();
    Livewire::actingAs($stranger)->test(Index::class)->assertDontSee('quer a sua ajuda');
    expect(fn () => app(ManageManagers::class)->accept($management, $stranger))->toThrow(ManagerException::class);

    $this->manager->forceFill(['email_verified_at' => null])->save();
    Livewire::actingAs($this->manager)->test(Index::class)->assertDontSee('quer a sua ajuda');
    expect(fn () => app(ManageManagers::class)->accept($management, $this->manager))->toThrow(ManagerException::class);
});

test('um locador não muda o administrador de outro', function (): void {
    $management = Rental::manage($this->landlord, $this->manager, [ManagerPermission::Leases]);
    $other = Rental::active()->landlord()->firstOrFail();
    foreach (['change', 'revoke', 'leave'] as $action) {
        Livewire::actingAs($other)->test(Index::class)->call($action, $management->id)->assertNotFound();
    }
    expect($management->refresh()->revoked_at)->toBeNull();
});

test('chamar de novo quem saiu pede outro aceite', function (): void {
    $management = Rental::manage($this->landlord, $this->manager, ManagerPermission::cases());
    Livewire::actingAs($this->manager)->test(Index::class)->call('leave', $management->id)->assertHasNoErrors();
    app(ManageManagers::class)->invite($this->landlord, $this->manager->email, [ManagerPermission::Finances]);
    expect(PropertyManager::query()->count())->toBe(1)->and($this->manager->managerPermissions())->toBe([]);
});

test('cada lista só mostra o que a permissão deixa', function (ManagerPermission $permission): void {
    Rental::manage($this->landlord, $this->manager, [$permission]);
    $tenant = $this->lease->tenant()->firstOrFail()->name;
    $screens = [
        'landlord.leases.index' => ManagerPermission::Leases,
        'landlord.inspections' => ManagerPermission::Leases,
        'landlord.charges' => ManagerPermission::Finances,
    ];
    foreach ($screens as $route => $needed) {
        $response = $this->actingAs($this->manager)->get(route($route))->assertOk();
        $permission === $needed ? $response->assertSee($tenant) : $response->assertDontSee($tenant);
    }

    $dashboard = $this->actingAs($this->manager)->get(route('landlord.dashboard'))->assertOk()->assertDontSee(route('landlord.properties.index'));
    $permission === ManagerPermission::Finances ? $dashboard->assertSee('Falta entrar') : $dashboard->assertDontSee('Falta entrar');
})->with(ManagerPermission::cases());

test('quem cuida de contratos envia um rascunho, e o locador vê quem foi', function (): void {
    Rental::manage($this->landlord, $this->manager, [ManagerPermission::Leases]);
    $draft = Rental::draft(landlord: $this->landlord)->lease()->firstOrFail();
    Livewire::actingAs($this->manager)->test(Leases\Show::class, ['lease' => $draft])->call('send')->assertHasNoErrors()->assertDontSee('Assinar contrato');

    Livewire::actingAs($this->landlord)->test(Index::class)->assertSee("{$this->manager->name} enviou um contrato para assinatura");
});

test('o contrato que o administrador lê não mostra os pagamentos sem o financeiro', function (): void {
    Rental::manage($this->landlord, $this->manager, [ManagerPermission::Leases]);
    Livewire::actingAs($this->manager)->test(Leases\Show::class, ['lease' => $this->lease])->assertDontSee('Mês a mês');
    Livewire::actingAs($this->landlord)->test(Leases\Show::class, ['lease' => $this->lease])->assertSee('Mês a mês');
    Livewire::actingAs($this->manager)->test(Landlord\Dashboard::class)->assertSee('A sua permissão não mostra os pagamentos');
});
