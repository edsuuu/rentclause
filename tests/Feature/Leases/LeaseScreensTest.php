<?php

declare(strict_types=1);

use App\Domain\EndReason;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SettlementStatus;
use App\Domain\SignatoryRole;
use App\Livewire\Guarantor;
use App\Livewire\Landlord;
use App\Livewire\Leases\Show;
use App\Livewire\Tenant;
use App\Models\Invitation;
use App\Models\Lease;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Services\Leases\SendSettlement;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 10:00');
});

test('o formulário mostra o artigo quando a condição passa do limite', function (string $field, string $value, string $article): void {
    $landlord = Rental::user();
    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) Rental::property($landlord)->id)
        ->set('tenantEmail', Rental::user()->email)
        ->set('startsOn', '2027-01-01')
        ->set('endsOn', '2027-10-31')
        ->set('rent', '1.850,00')
        ->set('guaranteeType', 'deposit')
        ->set('deposit', '5.550,00')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors('lease')
        ->assertSee($article);
    expect(Lease::query()->count())->toBe(0);
})->with([
    'caução' => ['deposit', '5.550,01', 'art. 38, § 2º'],
    'multa por atraso' => ['fine', '10,01', 'art. 9º'],
    'juros' => ['interest', '1,01', 'art. 1º'],
    'multa de saída' => ['exitFineRents', '11', 'art. 412'],
]);

test('o locador convida o fiador, vê o aviso do cônjuge e segue sem ele', function (): void {
    $lease = Rental::draft(['guarantee_type' => 'guarantor'])->lease()->sole();
    $landlord = $lease->landlord()->sole();
    $panel = Livewire::actingAs($landlord)->test(Landlord\Leases\Guarantor::class, ['lease' => $lease])
        ->set('guarantorEmail', 'fiador@example.com')->call('invite')->assertHasNoErrors()
        ->assertSee('Convite enviado')->assertDontSee('/convite/')
        ->call('cancelInvitation')->assertSee('Convidar fiador');
    expect(Invitation::query()->sole()->role)->toBe(SignatoryRole::Guarantor);

    $guarantor = Rental::user('Fiador de Teste');
    app(ManageGuarantor::class)->join($lease, SignatoryRole::Guarantor, $guarantor);
    Livewire::actingAs($guarantor)->test(Guarantor\Declaration::class, ['lease' => $lease->refresh()])
        ->set('maritalStatus', 'married')->call('save')->assertHasErrors('propertyRegime')
        ->set('propertyRegime', 'partial_community')->assertSee('art')->assertSee('1.647, III')
        ->call('save')->assertHasNoErrors()->assertSee('Declaração guardada');

    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease])->call('send')->assertHasErrors('lease')->assertSee('1.647, III');
    $panel->call('$refresh')->assertSee('Falta a autorização do cônjuge')
        ->call('waiveSpouse')->assertDispatched('guarantor-changed')->assertSee('O contrato diz que falta a autorização do cônjuge.');
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease])->assertSee('não autorizou esta fiança')->call('send')->assertHasNoErrors();
    expect($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature);
});

test('só o fiador do contrato mexe na declaração, e só o locador no painel', function (): void {
    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::PartialCommunity);

    Livewire::actingAs($lease->tenant()->sole())->test(Guarantor\Declaration::class, ['lease' => $lease])->assertNotFound();
    Livewire::actingAs($lease->guarantor()->sole())->test(Landlord\Leases\Guarantor::class, ['lease' => $lease])->assertNotFound();
    Livewire::actingAs($lease->guarantor()->sole())->test(Show::class, ['lease' => $lease])->assertNotFound();
});

test('o fiador recusa pela tela, e o locador lê o motivo e corrige', function (): void {
    $lease = Rental::guaranteed();
    app(LockVersion::class)->lock($lease->latestVersion()->sole());

    Livewire::actingAs($lease->guarantor()->sole())->test(Show::class, ['lease' => $lease->refresh()])
        ->assertDontSee('Mês a mês')
        ->call('decline')->assertHasErrors('reason')
        ->set('reason', 'Não conheço o locatário')->call('decline')
        ->assertRedirect(route('guarantor.leases.index'));

    $landlord = $lease->landlord()->sole();
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease->refresh()])->assertSee('Recusada')->assertSee('Editar rascunho');
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease, 'number' => 1])->assertSee('Não conheço o locatário')->assertSee('Assinatura recusada');
});

test('renovação pela tela: cria, envia e o locatário assina pelo aviso do painel', function (): void {
    $lease = Rental::active();
    $landlord = $lease->landlord()->sole();
    $tenant = $lease->tenant()->sole();

    Livewire::actingAs($landlord)->test(Landlord\Leases\Addendum::class, ['lease' => $lease])
        ->call('save')->assertHasErrors('addendum')
        ->set('newEndsOn', '2030-06-30')->call('save')
        ->assertRedirect(route('landlord.leases.version', [$lease->id, 2]));
    Livewire::actingAs($tenant)->test(Show::class, ['lease' => $lease, 'number' => 2])->assertNotFound();
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease, 'number' => 2])->assertSee('30/06/2030')->call('send')->assertHasNoErrors();

    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertSee('um aditivo')->assertSee(route('tenant.leases.version', [$lease->id, 2]));
    foreach ([$landlord, $tenant] as $user) {
        Livewire::actingAs($user)->test(Show::class, ['lease' => $lease, 'number' => 2])
            ->set('password', Rental::PASSWORD)->set('accepted', true)->call('sign')->assertHasNoErrors();
    }
    expect($lease->refresh()->ends_on->toDateString())->toBe('2030-06-30')
        ->and($lease->versions()->get()->last()->status)->toBe(LeaseVersionStatus::Signed);
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertDontSee('um aditivo');
});

test('o reajuste mostra o valor novo antes de gravar e a recusa da lei', function (): void {
    $lease = Rental::active(['adjustment_index' => 'ipca']);
    BusinessClock::fix('2027-12-20 10:00');

    Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Leases\Adjust::class, ['lease' => $lease])
        ->assertSet('adjustsOn', '2028-01-01')
        ->set('percent', '4,83')->assertSee('R$ 1.939,36')
        ->set('adjustsOn', '2027-12-31')->assertSee('Lei 10.192/2001')
        ->call('save')->assertHasErrors('adjustment')
        ->set('adjustsOn', '2028-01-01')->call('save')->assertRedirect(route('landlord.leases.show', $lease));
    expect($lease->terms()->count())->toBe(2);
});

test('o locatário vê a multa proporcional antes de confirmar a saída', function (): void {
    $lease = Rental::active(['exit_fine_rents' => 3]);
    $tenant = $lease->tenant()->sole();
    BusinessClock::fix('2028-08-01 10:00');

    Livewire::actingAs($tenant)->test(Tenant\ExitNotice::class)
        ->set('leavesOn', '2028-09-30')->assertSee('R$ 1.661,34')
        ->set('isJobTransfer', true)->assertSee('dispensa a multa')->assertDontSee('R$ 1.661,34')
        ->set('leavesOn', '2028-08-30')->assertDontSee('dispensa a multa')
        ->set('isJobTransfer', false)->set('leavesOn', '2028-07-01')->call('save')->assertHasErrors('leavesOn')
        ->set('leavesOn', '2028-09-30')->call('save')->assertHasNoErrors()
        ->assertSee('Você avisou que sai em');
    Livewire::actingAs($lease->landlord()->sole())->test(Show::class, ['lease' => $lease])->assertSee('Saída avisada para 30/09/2028');
    Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Leases\End::class, ['lease' => $lease])
        ->assertSet('endReason', 'vacated')->assertSet('noticedOn', '2028-08-01');

    Livewire::actingAs($tenant)->test(Tenant\ExitNotice::class)->call('withdraw')->assertSee('Avisar o locador que vou sair');
    Livewire::actingAs(Rental::user())->test(Tenant\ExitNotice::class)->assertSee('Nenhum contrato ativo')
        ->set('leaseId', (string) $lease->id)->set('leavesOn', '2028-09-30')->call('save')->assertNotFound();
});

test('encerrar pela tela recusa a retomada no prazo e leva ao acerto, que o locatário contesta', function (): void {
    $lease = Rental::active();
    $landlord = $lease->landlord()->sole();
    $tenant = $lease->tenant()->sole();
    BusinessClock::fix('2027-06-10 10:00');

    Livewire::actingAs($landlord)->test(Landlord\Leases\End::class, ['lease' => $lease])
        ->set('endReason', 'repossession')->call('save')->assertHasErrors('basis')
        ->set('basis', '47-iii')->call('save')->assertHasErrors('end')->assertSee('art. 4º')
        ->set('endReason', 'mutual_agreement')->call('save')
        ->assertRedirect(route('landlord.leases.settlement', $lease));

    Livewire::actingAs($tenant)->test(Tenant\Leases\Settlement::class, ['lease' => $lease->refresh()])->assertSee('O locador ainda prepara o acerto');
    Livewire::actingAs($landlord)->test(Landlord\Leases\Settlement::class, ['lease' => $lease])
        ->assertSet('deposit', '3.700,00')
        ->set('repairs', '200,00')->call('send')->assertHasErrors('settlement')
        ->set('repairsNote', 'Pintura da sala')->set('deposit', '3.699,99')->call('send')->assertSee('art. 38, § 2º')
        ->set('deposit', '3.752,40')->assertSee('R$ 3.752,40')->call('send')->assertHasNoErrors();

    Livewire::actingAs($tenant)->test(Tenant\Leases\Settlement::class, ['lease' => $lease])
        ->assertSee('Pintura da sala')->assertSee('Não aceito')
        ->call('dispute')->assertHasErrors('reason')
        ->set('reason', 'A sala já estava assim')->call('dispute')->assertRedirect(route('tenant.leases.settlement', $lease));
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Disputed);
    Livewire::actingAs($landlord)->test(Landlord\Leases\Settlement::class, ['lease' => $lease])->assertSee('A sala já estava assim')
        ->assertSet('repairs', '200,00')->assertSet('repairsNote', 'Pintura da sala')->assertSet('deposit', '3.752,40');
});

test('aceitar pela tela vale para a conta que estava aberta', function (): void {
    $lease = Rental::active();
    app(EndLease::class)->end($lease, EndReason::MutualAgreement, BusinessClock::today(), $lease->landlord()->sole());
    $send = fn (int $repairsCents) => app(SendSettlement::class)->send($lease->refresh(), $repairsCents, 'Pintura', 370_000, $lease->landlord()->sole());
    $send(10_000);

    $screen = Livewire::actingAs($lease->tenant()->sole())->test(Tenant\Leases\Settlement::class, ['lease' => $lease->refresh()]);
    $send(90_000);
    $screen->call('accept')->assertHasErrors('reason');
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Unanswered);

    Livewire::actingAs($lease->tenant()->sole())->test(Tenant\Leases\Settlement::class, ['lease' => $lease])->call('accept')->assertHasNoErrors();
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Accepted);
});
