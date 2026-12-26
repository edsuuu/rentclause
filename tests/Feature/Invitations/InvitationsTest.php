<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\InvitationStatus;
use App\Domain\LeaseStatus;
use App\Livewire\Landlord;
use App\Livewire\Leases\Show;
use App\Livewire\Tenant;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\User;
use App\Notifications\TenantInvitation;
use App\Services\Invitations\InviteTenant;
use App\Support\BusinessClock;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 09:00');
});

function inviteByForm(User $landlord, string $email): Testable
{
    return Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) Rental::property($landlord)->id)
        ->set('tenantEmail', $email)
        ->set('rent', '1.850,00')
        ->call('save');
}

/**
 * O link do último e-mail mandado a este endereço.
 */
function linkSentTo(string $email): string
{
    $url = '';
    Notification::assertSentOnDemand(TenantInvitation::class, function (TenantInvitation $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
        if ($notifiable->routes['mail'] !== $email) {
            return false;
        }
        $url = $notification->toMail($notifiable)->actionUrl;

        return true;
    });

    return $url;
}

test('quem não tem conta recebe o convite, cria a conta, aceita e tem o e-mail confirmado', function (): void {
    $landlord = Rental::user('Locador de Teste');
    inviteByForm($landlord, ' Convidada@Example.com ')->assertHasNoErrors()->assertRedirect(route('landlord.leases.index'));
    expect(Lease::query()->count())->toBe(0);
    $url = linkSentTo('convidada@example.com');

    $this->app['auth']->forgetGuards();
    $this->get($url)->assertOk()->assertSee('Locador de Teste')->assertSee('Criar conta');
    $this->get(route('register'))->assertSee('value="convidada@example.com"', escape: false);
    $this->post(route('register.store'), [
        'name' => 'Pessoa Convidada', 'cpf' => Rental::cpf(888), 'email' => 'convidada@example.com',
        'password' => Rental::PASSWORD, 'password_confirmation' => Rental::PASSWORD, 'privacy' => '1',
    ])->assertRedirect($url);

    $guest = User::query()->where('email', 'convidada@example.com')->sole();
    expect($guest->hasVerifiedEmail())->toBeFalse();
    $this->get($url)->assertOk()->assertSee('Aceitar convite');
    expect(Lease::query()->count())->toBe(0);
    $this->post($url)->assertRedirect(route('tenant.dashboard'));

    $lease = Lease::query()->sole();
    expect($guest->refresh()->hasVerifiedEmail())->toBeTrue()
        ->and($lease->tenant_id)->toBe($guest->id)
        ->and($lease->status)->toBe(LeaseStatus::Draft)
        ->and($lease->latestVersion()->sole()->contract()['rent_cents'])->toBe(185_000)
        ->and(Invitation::query()->sole()->status())->toBe(InvitationStatus::Accepted);

    $this->get(route('home'))->assertRedirect(route('tenant.dashboard'));
    Livewire::actingAs($guest)->test(Tenant\Dashboard::class)->assertSee('Locador de Teste está preparando o contrato');
});

test('com ou sem conta naquele e-mail, o locador recebe a mesma resposta, sem nome nem CPF antes do aceite', function (): void {
    $landlord = Rental::user('Locador de Teste');
    $guest = Rental::user('Pessoa Sigilosa');
    $secrets = [$guest->name, (string) $guest->cpf, Cpf::format((string) $guest->cpf)];

    $answers = [];
    foreach ([$guest->email, 'sem.conta@example.com'] as $email) {
        $form = inviteByForm($landlord, $email)->assertHasNoErrors()->assertRedirect(route('landlord.leases.index'));
        $invitation = Invitation::query()->where('email', $email)->sole();
        $pages = [json_encode([$form->snapshot, $form->effects], JSON_THROW_ON_ERROR)];
        foreach ([route('landlord.leases.index'), route('landlord.dashboard'), route('landlord.leases.invitation', $invitation), route('api.leases.index')] as $url) {
            $pages[] = (string) $this->actingAs($landlord)->get($url)->assertOk()->getContent();
        }
        foreach ($secrets as $secret) {
            expect(implode('', $pages))->not->toContain($secret);
        }
        $answers[] = [str_replace($email, '', (string) session('status')), $invitation->status()];
    }
    expect($answers[0])->toBe($answers[1])->and(Lease::query()->count())->toBe(0);

    $url = linkSentTo($guest->email);
    $this->app['auth']->forgetGuards();
    $this->get($url)->assertOk()->assertSee('Já tenho conta');
    $this->post(route('login.store'), ['email' => $guest->email, 'password' => Rental::PASSWORD])->assertRedirect($url);
    $this->post($url)->assertRedirect(route('tenant.dashboard'));
    Livewire::actingAs($landlord)->test(Show::class, ['lease' => Lease::query()->sole()])->assertSee($guest->name)->assertSee($secrets[2]);
});

test('o rascunho não troca de locatário, tenha ou não conta o outro e-mail', function (): void {
    $lease = Rental::draft()->lease()->sole();
    $stranger = Rental::user('Pessoa Sigilosa');

    foreach ([$stranger->email, 'sem.conta@example.com'] as $email) {
        Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Leases\Form::class, ['lease' => $lease])
            ->set('tenantEmail', $email)
            ->call('save')
            ->assertHasErrors('tenantEmail')
            ->assertSee('crie um contrato novo')
            ->assertDontSee($stranger->name);
    }
    expect($lease->refresh()->tenant_id)->not->toBe($stranger->id)
        ->and($lease->latestVersion()->sole()->content)->not->toContain($stranger->name);
    Notification::assertNothingSent();
});

test('convite vencido, usado, cancelado ou trocado não abre nem aceita', function (Closure $spoil): void {
    $guest = Rental::user('Convidada', isVerified: false);
    $invitation = Rental::invitation(Rental::user(), $guest->email);
    $spoil($invitation);
    $leaseCount = Lease::query()->count();
    $url = route('invitations.show', Rental::INVITATION_TOKEN);

    $this->get($url)->assertStatus(410);
    $this->actingAs($guest)->get($url)->assertStatus(410)->assertSee('não vale mais');
    $this->actingAs($guest)->post($url)->assertStatus(410);
    expect(Lease::query()->count())->toBe($leaseCount);
})->with([
    'vencido' => [fn (Invitation $invitation) => BusinessClock::fix('2027-01-17 09:00')],
    'usado' => [fn (Invitation $invitation) => test()->actingAs(User::query()->where('email', $invitation->email)->sole())->post(route('invitations.accept', Rental::INVITATION_TOKEN))->assertRedirect()],
    'cancelado' => [fn (Invitation $invitation) => app(InviteTenant::class)->cancel($invitation)],
    'reenviado' => [fn (Invitation $invitation) => app(InviteTenant::class)->resend($invitation)],
]);

test('no último minuto dos sete dias ainda vale', function (): void {
    $guest = Rental::user(isVerified: false);
    Rental::invitation(Rental::user(), $guest->email);
    BusinessClock::fix('2027-01-17 08:59');

    $this->actingAs($guest)->post(route('invitations.accept', Rental::INVITATION_TOKEN))->assertRedirect(route('tenant.dashboard'));
});

test('conta com outro e-mail não aceita, nem o próprio locador', function (): void {
    $landlord = Rental::user();
    $invitation = Rental::invitation($landlord, 'convidada@example.com');
    $url = route('invitations.show', Rental::INVITATION_TOKEN);

    foreach ([Rental::user(), $landlord] as $user) {
        $this->actingAs($user)->get($url)->assertForbidden()->assertDontSee('convidada@example.com')->assertDontSee('Aceitar convite');
        $this->actingAs($user)->post($url)->assertForbidden();
    }
    expect($invitation->refresh()->used_at)->toBeNull()->and(Lease::query()->count())->toBe(0);
});

test('o link do convite não aparece em nada que o locador recebe', function (): void {
    $landlord = Rental::user();
    $form = inviteByForm($landlord, 'convidada@example.com');
    $token = basename(linkSentTo('convidada@example.com'));
    $invitation = Invitation::query()->sole();
    expect($token)->toHaveLength(64)->and($invitation->token_hash)->toBe(hash('sha256', $token));

    $index = Livewire::actingAs($landlord)->test(Landlord\Leases\Index::class);
    $received = [
        json_encode($form->snapshot, JSON_THROW_ON_ERROR),
        json_encode($form->effects, JSON_THROW_ON_ERROR),
        json_encode($invitation, JSON_THROW_ON_ERROR),
        $index->html().json_encode($index->snapshot, JSON_THROW_ON_ERROR),
    ];
    foreach (['landlord.dashboard', 'landlord.leases.index', 'landlord.properties.index'] as $name) {
        $received[] = (string) $this->actingAs($landlord)->get(route($name))->assertOk()->getContent();
    }
    $received[] = (string) $this->actingAs($landlord)->get(route('landlord.leases.invitation', $invitation))->assertOk()->getContent();
    $received[] = (string) $this->actingAs($landlord)->getJson(route('api.leases.index'))->getContent();

    $index->call('resend', $invitation->id)->assertHasNoErrors()->assertSee('Convite reenviado');
    $received[] = $index->html().json_encode([$index->snapshot, $index->effects], JSON_THROW_ON_ERROR);
    $newHash = $invitation->refresh()->token_hash;

    foreach ($received as $content) {
        expect($content)->not->toContain($token)->not->toContain(hash('sha256', $token))->not->toContain($newHash)->not->toContain('/convite/');
    }
});

test('o locador vê o estado, reenvia, muda e cancela; o de outra pessoa não', function (): void {
    $landlord = Rental::user();
    $invitation = Rental::invitation($landlord, 'convidada@example.com');
    BusinessClock::fix('2027-01-20 09:00');

    $index = Livewire::actingAs($landlord)->test(Landlord\Leases\Index::class)->assertSee(InvitationStatus::Expired->label());
    $index->call('resend', $invitation->id)->assertSee(InvitationStatus::Pending->label())->assertSee('27/01/2027');

    Livewire::actingAs(Rental::user())->test(Landlord\Leases\Index::class)->assertDontSee('convidada@example.com')->call('cancel', $invitation->id)->assertNotFound();
    Livewire::actingAs(Rental::user())->test(Landlord\Leases\Form::class, ['invitation' => $invitation])->assertNotFound();

    $oldHash = $invitation->refresh()->token_hash;
    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class, ['invitation' => $invitation])
        ->assertSet('rent', '1.850,00')
        ->set('rent', '2.000,00')
        ->set('tenantEmail', 'outra@example.com')
        ->call('save')
        ->assertRedirect(route('landlord.leases.index'));
    expect($invitation->refresh()->terms['rent_cents'])->toBe(200_000)
        ->and($invitation->email)->toBe('outra@example.com')
        ->and($invitation->token_hash)->not->toBe($oldHash);

    $index->call('cancel', $invitation->id)->assertSee('Convite cancelado')->assertDontSee('outra@example.com');
    $index->call('resend', $invitation->id)->assertHasErrors('invitation');
});

test('condição que o contrato não aceita também não vira convite', function (): void {
    $landlord = Rental::user();
    Livewire::actingAs($landlord)->test(Landlord\Leases\Form::class)
        ->set('propertyId', (string) Rental::property($landlord)->id)
        ->set('tenantEmail', 'convidada@example.com')
        ->set('rent', '1.850,00')
        ->set('billingMode', 'prepaid')
        ->set('guaranteeType', 'insurance')
        ->call('save')
        ->assertHasErrors('lease');
    expect(Invitation::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('convites demais numa hora param', function (): void {
    $landlord = Rental::user();
    $invitation = Rental::invitation($landlord, 'convidada@example.com');
    $index = Livewire::actingAs($landlord)->test(Landlord\Leases\Index::class);
    foreach (range(1, 19) as $ignored) {
        $index->call('resend', $invitation->id)->assertHasNoErrors();
    }
    $hash = $invitation->refresh()->token_hash;

    $index->call('resend', $invitation->id)->assertHasErrors('invitation');
    expect($invitation->refresh()->token_hash)->toBe($hash);
});

test('convidar de novo manda outro link quando o anterior venceu ou não saiu, e só nesses casos', function (string $moment, bool $wasSent, bool $sendsAgain): void {
    $landlord = Rental::user();
    $invitation = Rental::invitation($landlord, 'convidada@example.com');
    $invitation->update(['sent_at' => $wasSent ? $invitation->sent_at : null]);
    $oldHash = $invitation->token_hash;
    BusinessClock::fix($moment);

    app(InviteTenant::class)->invite($invitation->property()->sole(), 'convidada@example.com', Rental::terms(['rent_cents' => 200_000]));
    expect($invitation->refresh()->status())->toBe(InvitationStatus::Pending)
        ->and($invitation->terms['rent_cents'])->toBe(200_000)
        ->and($invitation->token_hash !== $oldHash)->toBe($sendsAgain)
        ->and(Invitation::query()->count())->toBe(1);
    Notification::assertSentOnDemandTimes(TenantInvitation::class, $sendsAgain ? 2 : 1);
})->with([
    'vencido' => ['2027-01-17 09:00', true, true],
    'e-mail não saiu' => ['2027-01-10 09:05', false, true],
    'ainda vale' => ['2027-01-17 08:59', true, false],
]);
