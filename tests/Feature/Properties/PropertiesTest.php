<?php

declare(strict_types=1);

use App\Livewire\Landlord\Properties;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Services\Properties\StorePropertyPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
});

test('o locador cadastra e corrige o imóvel', function (): void {
    $landlord = Rental::user();
    $form = Livewire::actingAs($landlord)->test(Properties\Form::class)
        ->set('propertyName', ' Casa Azul ')
        ->set('postalCode', '123')
        ->set('street', 'Rua das Acácias')
        ->set('streetNumber', '120')
        ->set('district', 'Centro')
        ->set('city', 'Cidade Exemplo')
        ->set('state', 'XX')
        ->call('save')
        ->assertHasErrors(['postalCode', 'state']);
    $form->set('postalCode', '00000-000')->set('state', 'SP')->call('save')->assertHasNoErrors();

    $property = Property::query()->sole();
    $form->assertRedirect(route('landlord.properties.show', $property));
    expect($property->name)->toBe('Casa Azul')->and($property->postal_code)->toBe('00000000')->and($property->landlord_id)->toBe($landlord->id);

    Livewire::actingAs($landlord)->test(Properties\Form::class, ['property' => $property])
        ->assertSet('postalCode', '00000-000')
        ->set('streetNumber', '121')
        ->call('save')
        ->assertHasNoErrors();
    expect($property->refresh()->street_number)->toBe('121');
});

test('imóvel de outra pessoa não abre nem muda pelo componente', function (): void {
    $property = Rental::property(Rental::user());
    $stranger = Rental::user();

    Livewire::actingAs($stranger)->test(Properties\Form::class, ['property' => $property])->assertNotFound();
    Livewire::actingAs($stranger)->test(Properties\Show::class, ['property' => $property])->assertNotFound();
    Livewire::actingAs($stranger)->test(Properties\Index::class)->assertDontSee($property->name);
});

test('a foto é regravada em JPEG, reduzida e guardada em disco privado', function (): void {
    $landlord = Rental::user();
    $property = Rental::property($landlord);

    Livewire::actingAs($landlord)->test(Properties\Show::class, ['property' => $property])
        ->set('uploads', [UploadedFile::fake()->image('frente.png', 2400, 1200), UploadedFile::fake()->image('sala.webp', 400, 300)])
        ->assertHasNoErrors()
        ->assertSee('2 fotos guardadas.');

    $photo = $property->photos()->firstOrFail();
    expect($property->photos()->count())->toBe(2)
        ->and([$photo->width, $photo->height])->toBe([1600, 800])
        ->and(getimagesizefromstring((string) Storage::disk('local')->get($photo->path))['mime'])->toBe('image/jpeg');

    $response = $this->actingAs($landlord)->get(route('landlord.properties.photo', [$property, $photo->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->get('Cache-Control'))->toContain('private');
});

test('o que vem escondido no arquivo não é guardado', function (): void {
    $property = Rental::property(Rental::user());
    $contents = UploadedFile::fake()->image('foto.jpg', 200, 100)->getContent().'<?php echo "escondido";';

    $photo = app(StorePropertyPhoto::class)->store($property, $contents);

    expect(Storage::disk('local')->get($photo->path))->not->toContain('escondido');
});

test('foto falsa, de 20 MB e SVG são recusadas sem derrubar as outras', function (): void {
    $landlord = Rental::user();
    $property = Rental::property($landlord);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
    $refused = [
        'falsa' => UploadedFile::fake()->createWithContent('falsa.jpg', 'isto não é uma foto'),
        '20 MB' => UploadedFile::fake()->create('grande.jpg', 20 * 1024, 'image/jpeg'),
        'SVG' => UploadedFile::fake()->createWithContent('desenho.svg', $svg),
        'SVG com nome de JPEG' => UploadedFile::fake()->createWithContent('desenho.jpg', $svg),
        'GIF' => UploadedFile::fake()->image('animada.gif', 20, 20),
    ];

    foreach ($refused as $name => $file) {
        $component = Livewire::actingAs($landlord)->test(Properties\Show::class, ['property' => $property])->set('uploads', [$file]);
        expect($component->errors()->isNotEmpty())->toBeTrue($name)->and(PropertyPhoto::query()->count())->toBe(0, $name);
    }

    Livewire::actingAs($landlord)->test(Properties\Show::class, ['property' => $property])
        ->set('uploads', [$refused['falsa'], UploadedFile::fake()->image('boa.jpg', 300, 200)])
        ->assertHasErrors('uploads')
        ->assertSee('falsa.jpg')
        ->assertSee('Foto guardada.');
    expect(PropertyPhoto::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('properties'))->toHaveCount(1);
});

test('apagar a foto tira o arquivo, e só o dono apaga', function (): void {
    $landlord = Rental::user();
    $photo = Rental::photo(Rental::property($landlord));
    $stranger = Rental::user();

    Livewire::actingAs($stranger)->test(Properties\Show::class, ['property' => Rental::property($stranger)])->call('removePhoto', $photo->id)->assertNotFound();
    Storage::disk('local')->assertExists($photo->path);

    Livewire::actingAs($landlord)->test(Properties\Show::class, ['property' => $photo->property])->call('removePhoto', $photo->id)->assertSee('Foto apagada.');
    Storage::disk('local')->assertMissing($photo->path);
    expect(PropertyPhoto::query()->count())->toBe(0);
});

test('o limite de fotos por imóvel vale', function (): void {
    $landlord = Rental::user();
    $property = Rental::property($landlord);
    foreach (range(1, StorePropertyPhoto::MAX_PHOTOS) as $ignored) {
        Rental::photo($property, 40, 30);
    }

    Livewire::actingAs($landlord)->test(Properties\Show::class, ['property' => $property])
        ->assertSee('que é o limite')
        ->set('uploads', [UploadedFile::fake()->image('extra.jpg', 40, 30)])
        ->assertHasErrors('uploads');
    expect($property->photos()->count())->toBe(StorePropertyPhoto::MAX_PHOTOS);
});
