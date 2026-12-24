<?php

declare(strict_types=1);

use App\Domain\LeaseStatus;
use App\Livewire\Landlord;
use App\Livewire\Leases;
use App\Livewire\Tenant;
use App\Models\Lease;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Livewire\Livewire;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 09:00');
});

test('criar conta valida o CPF e manda o link de confirmação', function (): void {
    Notification::fake();
    $data = ['name' => 'Pessoa Nova', 'cpf' => '000.000.007-20', 'email' => 'Nova@Example.com', 'password' => 'senha de teste', 'password_confirmation' => 'senha de teste'];

    $this->post(route('register.store'), $data)->assertSessionHasErrors('cpf');
    $this->post(route('register.store'), [...$data, 'cpf' => Rental::cpf(777)])->assertRedirect();

    $user = User::query()->sole();
    expect($user->email)->toBe('nova@example.com')->and($user->cpf)->toBe(Rental::cpf(777))->and($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification): bool => $notification->toMail($user)->subject === 'Confirme o seu e-mail');
});

test('o locador cria, corrige e envia o contrato pela tela', function (): void {
    $landlord = Rental::user();
    $tenant = Rental::user();
    $property = Rental::property($landlord);

    $form = Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) $property->id)
        ->set('tenantEmail', $tenant->email)
        ->set('startsOn', '2027-01-01')
        ->set('endsOn', '2029-06-30')
        ->set('rent', '1.850,00')
        ->set('billingMode', 'prepaid')
        ->set('guaranteeType', 'deposit')
        ->call('save')
        ->assertHasErrors('billingMode')
        ->assertSee('art. 42');
    $form->set('billingMode', 'postpaid')->call('save')->assertHasNoErrors();

    $lease = Lease::query()->sole();
    $form->assertRedirect(route('landlord.leases.show', $lease));

    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class, ['lease' => $lease])
        ->assertSet('rent', '1.850,00')
        ->set('rent', '1.900,50')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::actingAs($landlord)->test(Leases\Show::class, ['lease' => $lease])
        ->assertSee('1.900,50')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee((string) $lease->latestVersion()->sole()->content_sha256);
    expect($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature);

    Livewire::actingAs($landlord)->test(Leases\Show::class, ['lease' => $lease])->call('send')->assertNotFound();
});

test('o formulário recusa imóvel de outro, e-mail sem conta e valor errado', function (): void {
    $landlord = Rental::user();
    $otherProperty = Rental::property(Rental::user());

    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) $otherProperty->id)
        ->set('tenantEmail', 'ninguem@example.com')
        ->set('rent', '-5')
        ->call('save')
        ->assertHasErrors(['propertyId', 'rent']);

    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) Rental::property($landlord)->id)
        ->set('tenantEmail', Rental::user(isVerified: false)->email)
        ->set('rent', '1.000,00')
        ->call('save')
        ->assertHasErrors('tenantEmail');
    expect(Lease::query()->count())->toBe(0);
});

test('conta sem e-mail confirmado não assina pela tela, nem chamando a ação direto', function (): void {
    $tenant = Rental::user(isVerified: false);
    $version = Rental::sent(tenant: $tenant);

    Livewire::actingAs($tenant)->test(Leases\Show::class, ['lease' => $version->lease()->sole()])
        ->assertSee('Confirme o seu e-mail antes de assinar')
        ->assertDontSee('Repita a sua senha')
        ->set('password', Rental::PASSWORD)
        ->set('accepted', true)
        ->call('sign')
        ->assertHasErrors('signature');
    expect($version->signatures()->count())->toBe(0);
});

test('as duas partes assinam pela tela e o contrato fica ativo', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->sole();

    foreach ([$lease->landlord()->sole(), $lease->tenant()->sole()] as $user) {
        Livewire::actingAs($user)->test(Leases\Show::class, ['lease' => $lease])
            ->assertSee('não usa certificado ICP-Brasil')
            ->set('password', Rental::PASSWORD)
            ->call('sign')
            ->assertHasErrors('accepted')
            ->set('password', Rental::PASSWORD)
            ->set('accepted', true)
            ->call('sign')
            ->assertHasNoErrors()
            ->assertSet('password', '');
    }

    expect($lease->refresh()->status)->toBe(LeaseStatus::Active);
});

test('contrato de outra pessoa não abre no componente', function (): void {
    Livewire::actingAs(Rental::user())->test(Leases\Show::class, ['lease' => Rental::active()])->assertNotFound();
});

test('o locatário vê valor, competência, vencimento e Pix simulado; depois de pagar, o locador vê a baixa', function (): void {
    $lease = Rental::active();
    $tenant = $lease->tenant()->sole();

    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)
        ->assertSee('R$ 1.850,00')
        ->assertSee('janeiro de 2027')
        ->assertSee('05/02/2027')
        ->call('openPayment')
        ->assertSee('Pagamento simulado')
        ->assertSee('000201')
        ->assertSeeHtml('data:image/svg+xml;base64,');

    $landlordDashboard = Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Dashboard::class)->assertSee('Em aberto');
    Rental::pay($lease->charges()->sole());

    $landlordDashboard->call('$refresh')->assertSee('Paga')->assertSee('Recibo 1');
    Livewire::actingAs($tenant)->test(Tenant\Dashboard::class)->assertSee('Nada a pagar');
});

test('provedor fora do ar vira aviso com nova tentativa, não tela quebrada', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->timeoutsBeforeCreate = 1;
    $lease = Rental::active();

    $dashboard = Livewire::actingAs($lease->tenant()->sole())->test(Tenant\Dashboard::class)
        ->call('openPayment')
        ->assertHasErrors('payment')
        ->assertSee('Gerando o Pix');

    $this->travel(31)->seconds();
    $dashboard->call('openPayment')->assertHasNoErrors()->assertSee('Pix copia e cola');
});

test('o recibo em PDF abre nas duas áreas', function (): void {
    $lease = Rental::active();
    $receipt = Rental::pay($lease->charges()->sole());

    foreach (['landlord', 'tenant'] as $role) {
        $response = $this->actingAs($lease->{$role}()->sole())->get(route('receipts.pdf', $receipt))->assertOk();
        expect($response->getContent())->toStartWith('%PDF-');
    }
});

test('o texto do recibo diz o que foi pago, item por item, e que é simulado', function (): void {
    $lease = Rental::active(['condo_fee_cents' => 40_000]);
    Rental::pay($lease->charges()->sole());
    $html = '';
    view()->composer('pdf.receipt', function (View $view) use (&$html): void {
        $html = json_encode($view->getData(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    });
    $this->actingAs($lease->tenant()->sole())->get(route('receipts.pdf', 1))->assertOk();

    expect($html)->toContain('Aluguel de janeiro de 2027')->toContain('Condomínio')->toContain('2.250,00')->toContain('"isSimulated":true');
});

test('as páginas levam a CSP sem unsafe', function (): void {
    $policy = (string) $this->get(route('login'))->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'")->toContain("frame-ancestors 'none'")->not->toContain('unsafe');
});
