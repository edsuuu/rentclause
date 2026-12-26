<?php

declare(strict_types=1);

use App\Domain\EndReason;
use App\Domain\LeaseStatus;
use App\Domain\LeaseVersionStatus;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SettlementStatus;
use App\Domain\SignatoryRole;
use App\Exceptions\LeaseException;
use App\Livewire\Guarantor;
use App\Livewire\Landlord;
use App\Livewire\Leases\Show;
use App\Livewire\Tenant;
use App\Models\ExitRequest;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Signature;
use App\Services\Leases\ApplyAdjustment;
use App\Services\Leases\CancelVersion;
use App\Services\Leases\DeclineVersion;
use App\Services\Leases\DraftAddendum;
use App\Services\Leases\DraftLease;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Services\Leases\SendSettlement;
use App\Services\Leases\SignVersion;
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

/**
 * O locador cancela o que estava enviado, muda o aluguel para R$ 9.999,00 e envia a versão nova.
 */
function replaceSent(Lease $lease): LeaseVersion
{
    app(CancelVersion::class)->cancel($lease->latestVersion()->sole(), 'Valor errado', $lease->landlord()->sole());

    return app(LockVersion::class)->lock(changeRent($lease));
}

function changeRent(Lease $lease): LeaseVersion
{
    return app(DraftLease::class)->update($lease->latestVersion()->sole(), $lease->property()->sole(), $lease->tenant()->sole(), Rental::terms(['rent_cents' => 999_900]));
}

test('quem leu uma versão não assina a que o locador enviou depois', function (string $password, bool $accepted): void {
    $lease = Rental::sent()->lease()->sole();
    $screen = Livewire::actingAs($lease->tenant()->sole())->test(Show::class, ['lease' => $lease])
        ->assertSee('R$ 1.850,00')->set('password', $password)->set('accepted', $accepted);
    $version = replaceSent($lease);

    $screen->call('sign')
        ->assertSee('O contrato mudou. Leia de novo antes de assinar.')->assertSee('R$ 9.999,00')
        ->assertSet('accepted', false);
    expect(Signature::query()->count())->toBe(0);

    $screen->set('password', Rental::PASSWORD)->call('sign')->assertHasErrors('accepted');
    $screen->set('password', Rental::PASSWORD)->set('accepted', true)->call('sign')->assertHasNoErrors();
    expect(Signature::query()->sole()->content_sha256)->toBe($version->content_sha256);
})->with(['tudo certo' => [Rental::PASSWORD, true], 'senha errada' => ['errada', true], 'sem marcar o aceite' => [Rental::PASSWORD, false]]);

test('quem leu um aditivo não assina o que o locador enviou depois', function (): void {
    $lease = Rental::active();
    $send = fn (int $rentCents): LeaseVersion => app(LockVersion::class)->lock(app(DraftAddendum::class)->create($lease, [
        'amounts' => ['starts_on' => '2027-02-01', 'rent_cents' => $rentCents, 'condo_fee_cents' => 0, 'property_tax_cents' => 0, 'discount_cents' => 0],
    ]));
    $read = $send(190_000);
    $screen = Livewire::actingAs($lease->tenant()->sole())->test(Show::class, ['lease' => $lease, 'number' => 2])
        ->assertSee('R$ 1.900,00')->set('password', Rental::PASSWORD)->set('accepted', true);
    app(CancelVersion::class)->cancel($read, 'Valor errado', $lease->landlord()->sole());
    $current = $send(999_900);

    $screen->call('sign')->assertHasErrors('signature')->assertSee('Envio cancelado')->assertDontSee('R$ 9.999,00');
    expect($read->signatures()->count() + $current->signatures()->count())->toBe(0)
        ->and(fn () => app(SignVersion::class)->sign($current, (string) $read->content_sha256, $lease->tenant()->sole(), Rental::PASSWORD, '203.0.113.7', ''))->toThrow(LeaseException::class, 'O contrato mudou')
        ->and($current->signatures()->count())->toBe(0);
});

test('a prévia que mudou em outra aba não é enviada', function (): void {
    $lease = Rental::draft()->lease()->sole();
    $screen = Livewire::actingAs($lease->landlord()->sole())->test(Show::class, ['lease' => $lease])->assertSee('R$ 1.850,00');
    changeRent($lease);

    $screen->call('send')->assertHasErrors('lease')->assertSee('O contrato mudou. Leia de novo antes de continuar.')->assertSee('R$ 9.999,00');
    expect($lease->latestVersion()->sole()->status)->toBe(LeaseVersionStatus::Draft);

    $screen->call('send')->assertHasNoErrors();
    expect($lease->latestVersion()->sole()->status)->toBe(LeaseVersionStatus::AwaitingSignature);
});

test('a declaração do fiador muda a prévia aberta, e o painel do próprio locador não vira alarme', function (): void {
    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::PartialCommunity);
    $screen = Livewire::actingAs($lease->landlord()->sole())->test(Show::class, ['lease' => $lease]);
    app(ManageGuarantor::class)->waiveSpouse($lease);
    $screen->dispatch('guarantor-changed')->assertHasNoErrors()->assertSee('não autorizou esta fiança');

    app(ManageGuarantor::class)->declare($lease, MaritalStatus::Single, null, $lease->guarantor()->sole());
    $screen->call('send')->assertHasErrors('lease');
    expect($lease->refresh()->status)->toBe(LeaseStatus::Draft);
});

test('cancelar e recusar valem só para a versão que estava na tela', function (string $role, string $action): void {
    $lease = Rental::sent()->lease()->sole();
    $screen = Livewire::actingAs($lease->{$role}()->sole())->test(Show::class, ['lease' => $lease])->set('reason', 'Não é o combinado');
    $version = replaceSent($lease);

    $screen->call($action)->assertNoRedirect()->assertSee('O contrato mudou');
    expect($version->refresh()->status)->toBe(LeaseVersionStatus::AwaitingSignature);
})->with([['landlord', 'cancel'], ['tenant', 'decline']]);

test('com o envio cancelado e nenhum outro no lugar, quem estava na página volta à lista com o aviso', function (string $role, string $action, string $password): void {
    $lease = Rental::guaranteed();
    app(LockVersion::class)->lock($lease->latestVersion()->sole());
    $person = $lease->{$role}()->sole();
    $screen = Livewire::actingAs($person)->test(Show::class, ['lease' => $lease->refresh()])
        ->set('password', $password)->set('accepted', true)->set('reason', 'Não é o combinado');
    app(CancelVersion::class)->cancel($lease->latestVersion()->sole(), 'Valor errado', $lease->landlord()->sole());

    $screen->call($action)->assertRedirect(route("{$role}.leases.index"));
    $this->get(route("{$role}.leases.index"))->assertOk()->assertSee('O locador cancelou este envio.');
    expect(Signature::query()->count())->toBe(0)
        ->and($lease->latestVersion()->sole()->status)->toBe(LeaseVersionStatus::Draft);
})->with([
    'assinar' => ['tenant', 'sign', Rental::PASSWORD],
    'assinar sem senha' => ['tenant', 'sign', ''],
    'recusar' => ['tenant', 'decline', ''],
    'fiador' => ['guarantor', 'sign', Rental::PASSWORD],
]);

test('se quem encerrou o envio foi outra parte, o aviso não culpa o locador, e estranho continua no 404', function (): void {
    $lease = Rental::guaranteed();
    $version = app(LockVersion::class)->lock($lease->latestVersion()->sole());
    $screen = Livewire::actingAs($lease->tenant()->sole())->test(Show::class, ['lease' => $lease->refresh()]);
    app(DeclineVersion::class)->decline($version, 'Não conheço o locatário', $lease->guarantor()->sole());

    $screen->call('sign')->assertRedirect(route('tenant.leases.index'));
    expect(session('status'))->toBe('Este envio foi recusado por quem ia assinar.');

    $this->actingAs(Rental::user());
    $screen->call('sign')->assertNotFound();
});

test('o acerto não sai com uma conta que o locador não viu', function (): void {
    $lease = Rental::active();
    app(EndLease::class)->end($lease, EndReason::MutualAgreement, BusinessClock::today(), $lease->landlord()->sole());
    $screen = Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Leases\Settlement::class, ['lease' => $lease->refresh()])->set('deposit', '3.752,40');
    Rental::pay($lease->charges()->sole());

    $screen->call('send')->assertHasErrors('settlement')->assertSee('A conta mudou');
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Open);

    $screen->call('send')->assertHasNoErrors();
    expect($lease->settlement()->sole()->status)->toBe(SettlementStatus::Unanswered);
});

test('o aviso de saída não guarda um custo que o locatário não viu', function (): void {
    $lease = Rental::active(['exit_fine_rents' => 3, 'adjustment_index' => 'ipca']);
    BusinessClock::fix('2028-01-05 10:00');
    $screen = Livewire::actingAs($lease->tenant()->sole())->test(Tenant\ExitNotice::class)->set('leavesOn', '2028-09-30')->assertSee('R$ 1.661,34');
    app(ApplyAdjustment::class)->apply($lease, 1_000, BusinessClock::today(), $lease->landlord()->sole());

    $screen->call('save')->assertHasErrors('exit')->assertSee('R$ 1.827,48');
    expect(ExitRequest::query()->count())->toBe(0);

    $screen->call('save')->assertHasNoErrors();
    expect(ExitRequest::query()->sole()->fine_cents)->toBe(182_748);
});
