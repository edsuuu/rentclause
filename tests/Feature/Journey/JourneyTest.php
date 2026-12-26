<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\LeaseStatus;
use App\Domain\SettlementStatus;
use App\Livewire\Landlord;
use App\Livewire\Leases\Show;
use App\Livewire\Tenant;
use App\Models\Lease;
use App\Models\PaymentRequest;
use App\Models\Property;
use App\Models\User;
use App\Support\BusinessClock;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LifecycleSeeder;
use Database\Seeders\PropertySeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

/*
 * A jornada do critério 3 pelas telas, sem navegador. tests/e2e/journey.spec.ts faz o mesmo caminho, com os mesmos
 * valores, em Chromium, Firefox e WebKit.
 */

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 10:00');
    $this->seed(DatabaseSeeder::class);
});

function on(string $instant): void
{
    BusinessClock::fix($instant);
    test()->artisan('charges:generate')->assertSuccessful();
}

/**
 * Abre o Pix na área do locatário e paga no simulador.
 */
function payNext(User $tenant, string $total): void
{
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertSee($total)->call('openPayment')->assertHasNoErrors();
    $paymentRequest = PaymentRequest::query()->latest('id')->firstOrFail();
    test()->post(route('simulator.pay', $paymentRequest->provider_payment_id))->assertSessionHasNoErrors();
    expect($paymentRequest->charge()->sole()->status)->toBe(ChargeStatus::Paid);
}

test('atraso com multa e juros, reajuste aos 12 meses e saída antes do prazo com acerto aceito', function (): void {
    $landlord = User::query()->where('email', UserSeeder::LANDLORD)->sole();
    $tenant = User::query()->where('email', UserSeeder::NEW_TENANT)->sole();
    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) Property::query()->where('name', PropertySeeder::VACANT)->sole()->id)
        ->set('tenantEmail', $tenant->email)
        ->set('startsOn', '2027-01-01')->set('endsOn', '2029-06-30')
        ->set('rent', '1.850,00')
        ->set('guaranteeType', 'deposit')->set('deposit', '3.700,00')
        ->set('dueDay', '5')
        ->set('fine', '2')->set('interest', '1')->set('adjustmentIndex', 'ipca')->set('exitFineRents', '3')
        ->call('save')->assertHasNoErrors();
    $lease = Rental::acceptInvitation($tenant);
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease])->call('send')->assertHasNoErrors();
    foreach ([$landlord, $tenant] as $user) {
        Livewire::actingAs($user)->test(Show::class, ['lease' => $lease->refresh()])->set('password', UserSeeder::PASSWORD)->set('accepted', true)->call('sign')->assertHasNoErrors();
    }
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active);

    // Janeiro vence em 5 de fevereiro. Dez dias depois: 2% de multa e 1% ao mês, por dia.
    on('2027-02-15 10:00');
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertSeeInOrder(['Multa por atraso', 'R$ 37,00', 'Juros por atraso', 'R$ 6,16']);
    payNext($tenant, 'R$ 1.893,16');

    foreach (['03', '04', '05', '06', '07', '08', '09', '10', '11', '12'] as $month) {
        on("2027-{$month}-04 10:00");
        payNext($tenant, 'R$ 1.850,00');
    }

    BusinessClock::fix('2027-12-20 10:00');
    Livewire::actingAs($landlord)->test(Landlord\Leases\Adjust::class, ['lease' => $lease->refresh()])
        ->set('percent', '4,83')->set('adjustsOn', '2027-12-31')->assertSee('Lei 10.192/2001')
        ->set('adjustsOn', '2028-01-01')->assertSee('R$ 1.939,36')
        ->call('save')->assertHasNoErrors();

    on('2028-01-04 10:00');
    payNext($tenant, 'R$ 1.850,00');
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertSee('R$ 1.939,36')->assertSee('05/02/2028');

    BusinessClock::fix('2028-01-10 10:00');
    // Multa inteira de três aluguéis, na proporção dos 501 dias que faltam em 912.
    Livewire::actingAs($tenant)->test(Tenant\ExitNotice::class)->set('leaseId', (string) $lease->id)->set('leavesOn', '2028-02-15')
        ->assertSee('R$ 3.196,11')
        ->call('save')->assertHasNoErrors();

    on('2028-02-15 10:00');
    Livewire::actingAs($landlord)->test(Landlord\Leases\End::class, ['lease' => $lease->refresh()])
        ->assertSet('endReason', 'vacated')->assertSet('noticedOn', '2028-01-10')
        ->call('save')->assertHasNoErrors();
    Livewire::actingAs($landlord)->test(Landlord\Leases\Settlement::class, ['lease' => $lease->refresh()])
        ->set('deposit', '3.950,00')->set('repairs', '250,00')->set('repairsNote', 'Fechadura quebrada')
        ->assertViewHas('term', fn (array $term): bool => $term['balance_cents'] === 248_382 && array_column($term['items'], 'amount_cents') === [198_460, 193_936, -93_625, 319_611, 25_000, -395_000])
        ->call('send')->assertHasNoErrors();
    Livewire::actingAs($tenant)->test(Tenant\Leases\Settlement::class, ['lease' => $lease->refresh()])->assertSee('Fechadura quebrada')->call('accept')->assertHasNoErrors();
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Accepted)
        ->and($lease->refresh()->status)->toBe(LeaseStatus::Ended);

    on('2028-06-10 10:00');
    expect($lease->charges()->orderBy('competence')->pluck('competence')->last())->toBe('2028-02');
    $this->artisan('contracts:verify', ['lease' => $lease->id])->assertSuccessful();
});

test('o locador encerra e as cobranças param, sem o locatário entrar', function (): void {
    $landlord = User::query()->where('email', UserSeeder::LIFECYCLE_LANDLORD)->sole();
    $lease = Lease::query()->whereRelation('property', 'name', LifecycleSeeder::ADJUSTED)->sole();
    on('2027-03-20 10:00');
    Livewire::actingAs($landlord)->test(Landlord\Leases\End::class, ['lease' => $lease])
        ->set('keysReturnedOn', '2027-02-10')->set('endReason', 'mutual_agreement')
        ->call('save')->assertHasNoErrors();

    on('2027-06-10 10:00');
    expect($lease->charges()->where('status', '!=', ChargeStatus::Canceled)->max('competence'))->toBe('2027-02')
        ->and($lease->settlement()->sole()->status)->toBe(SettlementStatus::Open);
});
