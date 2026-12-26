<?php

declare(strict_types=1);

use App\Domain\InspectionKind;
use App\Domain\ManagerPermission;
use App\Exceptions\InspectionException;
use App\Livewire\Inspections\Show;
use App\Livewire\Landlord;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Services\Inspections\ManageInspection;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
    $this->service = app(ManageInspection::class);
    $this->inspection = $this->service->start($this->lease, InspectionKind::Entry, $this->landlord);
    $this->room = $this->service->addRoom($this->inspection, 'Cozinha');
});

test('a vistoria aceita pelas duas partes recusa foto nova, texto novo, cômodo e exclusão', function (): void {
    $photo = $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord);
    $revision = $this->inspection->refresh()->revision;
    $this->service->accept($this->inspection, $revision, $this->landlord);
    expect($this->inspection->refresh()->isLocked())->toBeFalse();
    $this->service->accept($this->inspection, $revision, $this->tenant);
    expect($this->inspection->refresh()->isLocked())->toBeTrue();

    foreach ([
        fn () => $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord),
        fn () => $this->service->describeRoom($this->room, 'Outra coisa'),
        fn () => $this->service->addRoom($this->inspection, 'Sala'),
        fn () => $this->service->removePhoto($photo, $this->landlord),
    ] as $change) {
        expect($change)->toThrow(InspectionException::class, 'Ela não muda mais');
    }

    Livewire::actingAs($this->tenant)->test(Show::class, ['inspection' => $this->inspection])
        ->assertDontSee('Enviar fotos')
        ->set("uploads.{$this->room->id}", [UploadedFile::fake()->image('nova.jpg')])->assertHasErrors("uploads.{$this->room->id}");
    expect(InspectionPhoto::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles("inspections/{$this->inspection->id}"))->toHaveCount(1);
});

test('mudar depois do aceite desfaz o aceite, e aceitar uma tela velha não vale', function (): void {
    $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord);
    $seen = $this->inspection->refresh()->revision;
    $this->service->accept($this->inspection, $seen, $this->landlord);
    $this->service->describeRoom($this->room, 'Pia trincada');
    expect($this->inspection->refresh()->landlord_accepted_at)->toBeNull();

    Livewire::actingAs($this->tenant)->test(Show::class, ['inspection' => $this->inspection])
        ->call('accept', $seen)->assertHasErrors('accept')->assertSee('Confira de novo antes de aceitar');
    expect($this->inspection->refresh()->tenant_accepted_at)->toBeNull();
});

test('o que foi digitado e não guardado entra antes do aceite, e o aceite pede outra leitura', function (): void {
    $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord);
    $revision = $this->inspection->refresh()->revision;

    Livewire::actingAs($this->tenant)->test(Show::class, ['inspection' => $this->inspection])
        ->set("notes.{$this->room->id}", 'Torneira pingando')->call('accept', $revision)->assertHasErrors('accept');
    expect($this->room->refresh()->notes)->toBe('Torneira pingando');
});

test('vistoria sem foto não se aceita, e o administrador monta mas não aceita', function (): void {
    expect(fn () => $this->service->accept($this->inspection, $this->inspection->refresh()->revision, $this->landlord))->toThrow(InspectionException::class, 'pelo menos uma foto');

    $manager = Rental::user('Administrador de Teste');
    Rental::manage($this->landlord, $manager, [ManagerPermission::Leases]);
    $this->service->addPhoto($this->room, Rental::photoContents(), $manager);
    Livewire::actingAs($manager)->test(Show::class, ['inspection' => $this->inspection])
        ->assertDontSee('Aceitar vistoria')->call('accept', $this->inspection->refresh()->revision)->assertHasErrors('accept');
});

test('as fotos entram por cômodo, a que não é foto é recusada e cada um só apaga a sua', function (): void {
    Livewire::actingAs($this->landlord)->test(Show::class, ['inspection' => $this->inspection])
        ->set("uploads.{$this->room->id}", [UploadedFile::fake()->image('pia.jpg', 400, 300), UploadedFile::fake()->createWithContent('falsa.jpg', 'não é foto')])
        ->assertSee('Foto guardada em Cozinha.')->assertSee('falsa.jpg');
    $photo = InspectionPhoto::query()->sole();
    expect($photo->sha256)->toBe(hash('sha256', (string) Storage::disk('local')->get($photo->path)));

    Livewire::actingAs($this->tenant)->test(Show::class, ['inspection' => $this->inspection])->call('removePhoto', $photo->id)->assertHasErrors('inspection');
    expect(InspectionPhoto::query()->count())->toBe(1);
    Livewire::actingAs($this->landlord)->test(Show::class, ['inspection' => $this->inspection])->call('removePhoto', $photo->id)->assertHasNoErrors();
    Storage::disk('local')->assertMissing($photo->path);
});

test('a saída nasce com os cômodos da entrada e mostra as duas lado a lado', function (): void {
    $before = $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord);
    $this->service->describeRoom($this->room, 'Sem marca');
    $exit = $this->service->start($this->lease, InspectionKind::Exit, $this->landlord);
    $room = $exit->rooms()->sole();
    $after = $this->service->addPhoto($room, Rental::photoContents(), $this->tenant);

    $this->actingAs($this->tenant)->get(route('tenant.inspections.show', $exit))->assertOk()
        ->assertSeeInOrder(['Cozinha', 'Na entrada', route('inspections.photo', [$this->inspection, $before]), 'Sem marca', 'Na saída', route('inspections.photo', [$exit, $after])], false);
    expect($this->service->start($this->lease, InspectionKind::Exit, $this->landlord)->id)->toBe($exit->id);
});

test('foto de uma vistoria não abre pelo endereço de outra, e cômodo de outra não se alcança', function (): void {
    $photo = $this->service->addPhoto($this->room, Rental::photoContents(), $this->landlord);
    $exit = $this->service->start($this->lease, InspectionKind::Exit, $this->landlord);
    $this->actingAs($this->landlord)->get(route('inspections.photo', [$exit, $photo]))->assertNotFound();
    Livewire::actingAs($this->landlord)->test(Show::class, ['inspection' => $exit])->call('removeRoom', $this->room->id)->assertNotFound();
    expect($this->room->refresh()->exists)->toBeTrue();
});

test('a tela do locador só começa vistoria de contrato dele', function (): void {
    $other = Rental::active();
    Livewire::actingAs($this->landlord)->test(Landlord\Inspections\Index::class)->call('start', $this->lease->id, 'exit')->assertRedirect();
    Livewire::actingAs($this->landlord)->test(Landlord\Inspections\Index::class)->call('start', $other->id, 'entry')->assertNotFound();
    expect(Inspection::query()->count())->toBe(2);
    expect(DB::table('inspections')->where('lease_id', $other->id)->count())->toBe(0);
});
