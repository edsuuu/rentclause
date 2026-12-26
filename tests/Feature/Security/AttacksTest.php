<?php

declare(strict_types=1);

use App\Domain\LeaseStatus;
use App\Domain\MaintenanceStatus;
use App\Livewire\Landlord;
use App\Livewire\Leases\Show;
use App\Livewire\Tenant;
use App\Models\ExitRequest;
use App\Models\FakeCharge;
use App\Models\MaintenanceRequest;
use App\Models\PaymentRequest;
use App\Models\Signature;
use App\Models\User;
use App\Services\Maintenance\ManageMaintenance;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Support\Rental;

/*
 * O que alguém mal-intencionado tenta com uma conta de verdade, ou sem nenhuma. A troca de número na URL está em
 * AccessMatrixTest; o arquivo malicioso, em PropertiesTest; o aviso forjado, em PaymentTest e AsaasTest.
 */

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    $this->withoutVite();
    BusinessClock::fix('2027-01-10 10:00');
});

test('o locador não assina pelo locatário, nem sabendo a senha dele', function (): void {
    $version = Rental::sent();
    $lease = $version->lease()->sole();
    [$landlord, $tenant] = [$lease->landlord()->sole(), $lease->tenant()->sole()];
    $tenant->forceFill(['password' => 'senha só do locatário'])->save();

    foreach ([Rental::PASSWORD, 'senha só do locatário', Rental::PASSWORD] as $password) {
        Livewire::actingAs($landlord)->test(Show::class, ['lease' => $lease])
            ->set('password', $password)->set('accepted', true)->call('sign');
    }
    $headers = ['Authorization' => 'Bearer '.$landlord->createToken('Aparelho')->plainTextToken];
    foreach (['senha só do locatário', Rental::PASSWORD] as $password) {
        $this->postJson("/api/v1/leases/{$lease->id}/versions/1/signatures", ['password' => $password, 'accepted' => true, 'user_id' => $tenant->id, 'email' => $tenant->email], $headers);
    }

    expect(Signature::query()->pluck('user_id')->all())->toBe([$landlord->id])
        ->and($lease->refresh()->status)->not->toBe(LeaseStatus::Active);
});

test('todo número de registro guardado na tela é travado', function (): void {
    $unlocked = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Livewire'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $class = 'App\\Livewire\\'.str_replace('/', '\\', mb_substr((string) $file, mb_strlen(app_path('Livewire/')), -4));
        if (! is_subclass_of($class, Component::class)) {
            continue;
        }
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $isNumber = str_contains((string) $property->getType(), 'int') && preg_match('/(Id|number|revision)$/', $property->getName()) === 1;
            if ($isNumber && empty($property->getAttributes(Locked::class))) {
                $unlocked[] = "{$class}::{$property->getName()}";
            }
        }
    }

    // O seletor do painel escolhe entre os contratos da própria pessoa; o teste seguinte manda o número de outro.
    expect($unlocked)->toBe([Landlord\Dashboard::class.'::leaseId']);

    $lease = Rental::active();
    expect(fn () => Livewire::actingAs($lease->tenant()->sole())->test(Show::class, ['lease' => $lease])->set('leaseId', Rental::active()->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('contrato alheio escolhido no seletor não abre, não avisa saída e não abre chamado', function (): void {
    $lease = Rental::active(['exit_fine_rents' => 3]);
    $other = Rental::active(['exit_fine_rents' => 3]);
    $tenant = $lease->tenant()->sole();

    foreach ([(string) $other->id, (string) $lease->id] as $leaseId) {
        rescue(fn () => Livewire::actingAs($tenant)->test(Tenant\ExitNotice::class)->set('leaseId', $leaseId)->set('leavesOn', '2027-03-10')->call('save'), report: false);
        rescue(fn () => Livewire::actingAs($tenant)->test(Tenant\Maintenance\Index::class)->set('leaseId', $leaseId)->set('title', 'Porta')->set('body', 'Não fecha')->call('open'), report: false);
    }
    // Só o próprio contrato, tentado por último, deixa registro: as mesmas chamadas funcionam quando são de quem pode.
    expect(ExitRequest::query()->pluck('lease_id')->all())->toBe([$lease->id])
        ->and(MaintenanceRequest::query()->pluck('lease_id')->all())->toBe([$lease->id]);

    Livewire::actingAs($lease->landlord()->sole())->test(Landlord\Dashboard::class)
        ->set('leaseId', $other->id)
        ->assertDontSee($other->tenant()->sole()->email)
        ->assertViewHas('lease', fn (?array $shown): bool => is_null($shown) || ! str_contains((string) json_encode($shown), "/contratos/{$other->id}"));
});

test('valor mandado pelo navegador é ignorado', function (): void {
    $charge = Rental::active()->charges()->sole();
    $tenant = $charge->lease()->sole()->tenant()->sole();

    $this->postJson("/api/v1/charges/{$charge->id}/payment", ['amount' => 1, 'amount_cents' => 1, 'total_cents' => 1, 'partial_cents' => 1], ['Authorization' => 'Bearer '.$tenant->createToken('Aparelho')->plainTextToken])->assertSuccessful();
    $paymentRequest = PaymentRequest::query()->sole();
    expect($paymentRequest->amount_cents)->toBe($charge->total_cents);

    $this->post(route('simulator.pay', $paymentRequest->provider_payment_id), ['amount' => 1, 'amount_cents' => 1])->assertRedirect();
    expect(FakeCharge::query()->sole()->paid_cents)->toBe($charge->total_cents);
});

test('criar conta não aceita e-mail já confirmado nem outro campo escondido', function (): void {
    $this->post(route('register.store'), [
        'id' => 999, 'name' => 'Pessoa Apressada', 'cpf' => Rental::cpf(777), 'email' => 'apressada@example.com', 'email_verified_at' => '2027-01-01 00:00:00',
        'password' => Rental::PASSWORD, 'password_confirmation' => Rental::PASSWORD, 'privacy' => '1',
    ])->assertRedirect();

    $user = User::query()->where('email', 'apressada@example.com')->sole();
    expect($user->id)->not->toBe(999)->and($user->hasVerifiedEmail())->toBeFalse();
});

test('cinco senhas erradas travam a entrada por um minuto, mesmo com a senha certa depois', function (): void {
    $user = Rental::user();
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => "errada {$attempt}"])->assertRedirect();
    }

    $this->post(route('login.store'), ['email' => mb_strtoupper($user->email), 'password' => Rental::PASSWORD])->assertTooManyRequests();
    $this->assertGuest();

    $this->travel(61)->seconds();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => Rental::PASSWORD])->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

test('trocar de e-mail a cada tentativa também trava', function (string $path): void {
    $statuses = [];
    foreach (range(1, 31) as $attempt) {
        $statuses[] = $this->postJson($path, ['email' => "alvo{$attempt}@example.com", 'password' => 'senha comum', 'device_name' => 'Robô', 'platform' => 'android'])->getStatusCode();
    }

    expect(array_unique(array_slice($statuses, 0, 30)))->toBe([422])->and($statuses[30])->toBe(429);
})->with(['web' => ['/entrar'], 'API' => ['/api/v1/auth/token']]);

test('pedido com endereço forjado é recusado antes de virar link no e-mail', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        $this->get('http://atacante.example/recuperar-senha')->assertBadRequest();
        $this->get(config('app.url').'/recuperar-senha')->assertOk();
    } finally {
        Request::setTrustedHosts([]);
    }
});

test('texto com script aparece como texto nas duas áreas', function (): void {
    $script = '<script>alert(1)</script>';
    $lease = Rental::active(tenant: Rental::user("Ana {$script}"));
    [$landlord, $tenant] = [$lease->landlord()->sole(), $lease->tenant()->sole()];
    $lease->property()->sole()->update(['name' => "Casa {$script}"]);
    $request = app(ManageMaintenance::class)->open($lease, $tenant, "Porta {$script}", "Não fecha {$script}");
    app(ManageMaintenance::class)->changeStatus($request, MaintenanceStatus::InProgress, $landlord);

    $pages = [
        [$landlord, ['landlord.dashboard', 'landlord.leases.index', 'landlord.charges', 'landlord.maintenance'], ['landlord.leases.show' => $lease, 'landlord.maintenance.show' => $request]],
        [$tenant, ['tenant.dashboard', 'tenant.leases.index', 'tenant.maintenance'], ['tenant.leases.show' => $lease, 'tenant.maintenance.show' => $request]],
    ];
    foreach ($pages as [$user, $names, $records]) {
        foreach ([...array_map(route(...), $names), ...array_map(fn (string $name): string => route($name, $records[$name]), array_keys($records))] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertDontSee($script, escape: false);
        }
    }
});

test('nem a página de erro sai sem os cabeçalhos de proteção', function (string $path, int $status): void {
    $response = $this->get($path)->assertStatus($status)->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $response->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")->not->toContain('unsafe');
})->with([['/nao-existe', 404], ['/convite/'.str_repeat('a', 64), 410], ['/api/v1/me', 401]]);

test('só o proxy configurado diz qual é o IP da pessoa', function (?string $proxies, string $expected): void {
    config(['trustedproxy.proxies' => $proxies]);

    try {
        $this->get(route('login'), ['X-Forwarded-For' => '203.0.113.50'])->assertOk();
        expect(request()->ip())->toBe($expected);
    } finally {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    }
})->with([[null, '127.0.0.1'], ['127.0.0.1', '203.0.113.50']]);
