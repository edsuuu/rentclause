<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Rental;

/*
 * docs/api/examples/*.json é conferido aqui com a resposta de verdade. Mudou a API de propósito? Rode
 * UPDATE_API_EXAMPLES=1 vendor/bin/pest tests/Feature/Api/ExamplesTest.php e confira o que mudou.
 */

beforeEach(function (): void {
    Storage::fake('local');
    $this->travelTo('2027-02-10 12:00:00');
});

function expectExample(string $name, TestResponse $response): void
{
    // O que muda a cada execução vira texto fixo.
    $body = preg_replace(
        ['#http://127\.0\.0\.1:4761#', '#sim_[a-z0-9]{24}#', '#\d+\|[A-Za-z0-9]{40,}#'],
        ['https://rentclause.example', 'sim_exemplo', '1|token-de-exemplo'],
        json_encode($response->json(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    )."\n";
    $path = base_path("docs/api/examples/{$name}.json");
    if (getenv('UPDATE_API_EXAMPLES') === '1') {
        file_put_contents($path, $body);
    }

    // PostgreSQL e MySQL não voltam a numeração quando o teste desfaz a transação: o número do registro não conta.
    // Ele também entra no fim do código Pix, com o CRC, e no hash do contrato.
    $withoutIds = fn (string $json): string => (string) preg_replace(
        ['/"((?:\w+_)?id)": \d+/', '/62\d{2}05\d{2}SIMULADO\d+6304[0-9A-F]{4}/', '/"content_sha256": "[0-9a-f]{64}"/'],
        ['"$1": 1', 'SIMULADO', '"content_sha256": "hash"'],
        $json,
    );

    expect($withoutIds($body))->toBe($withoutIds((string) file_get_contents($path)), "docs/api/examples/{$name}.json não é mais o que a API responde");
}

/**
 * @return array{User, User}
 */
function people(): array
{
    $landlord = Rental::user('Helena Exemplo');
    $tenant = Rental::user('Bruno Exemplo');
    $landlord->forceFill(['cpf' => Rental::cpf(901), 'email' => 'locador@example.com'])->save();
    $tenant->forceFill(['cpf' => Rental::cpf(902), 'email' => 'locatario@example.com'])->save();

    return [$landlord, $tenant];
}

function signIn(string $email = 'locatario@example.com'): TestResponse
{
    return test()->postJson('/api/v1/auth/token', [
        'email' => $email, 'password' => Rental::PASSWORD, 'device_name' => 'Celular do Bruno', 'platform' => 'android',
    ]);
}

test('os exemplos da API são as respostas de verdade', function (): void {
    [$landlord, $tenant] = people();
    $lease = Rental::active(['condo_fee_cents' => 40_000], $landlord, $tenant);
    [$january, $february] = $lease->charges()->get()->all();
    $receipt = Rental::pay($january);

    $signIn = signIn()->assertCreated();
    expectExample('auth-token', $signIn);
    $this->withToken($signIn->json('token'));

    expectExample('me', $this->getJson('/api/v1/me')->assertOk());
    expectExample('next-charge', $this->getJson('/api/v1/tenant/next-charge')->assertOk());
    expectExample('charges', $this->getJson('/api/v1/charges')->assertOk());
    expectExample('charge', $this->getJson("/api/v1/charges/{$january->id}")->assertOk());
    expectExample('payment', $this->postJson("/api/v1/charges/{$february->id}/payment")->assertOk());
    expectExample('receipts', $this->getJson('/api/v1/receipts')->assertOk());
    expectExample('leases', $this->getJson('/api/v1/leases')->assertOk());
    expectExample('lease', $this->getJson("/api/v1/leases/{$lease->id}")->assertOk());
    expectExample('devices', $this->getJson('/api/v1/devices')->assertOk());
    expectExample('error-not-found', $this->getJson('/api/v1/charges/999999')->assertNotFound());
    expectExample('error-payment', $this->postJson("/api/v1/charges/{$january->id}/payment")->assertUnprocessable());
    expectExample('error-validation', $this->postJson('/api/v1/auth/token')->assertUnprocessable());

    foreach (["/api/v1/leases/{$lease->id}/pdf", "/api/v1/receipts/{$receipt->id}/pdf"] as $path) {
        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->getContent())->toStartWith('%PDF-');
    }
});

test('assinar pela API exige e-mail confirmado, senha e aceite', function (): void {
    [$landlord, $tenant] = people();
    $tenant->forceFill(['email_verified_at' => null])->save();
    $version = Rental::sent([], $landlord, $tenant);
    $path = "/api/v1/leases/{$version->lease_id}/versions/1/signatures";
    $this->withToken(signIn()->json('token'));

    $this->postJson($path, ['password' => Rental::PASSWORD])->assertUnprocessable()->assertJsonValidationErrors('accepted');
    expectExample('error-email-not-verified', $this->postJson($path, ['password' => Rental::PASSWORD, 'accepted' => true])->assertUnprocessable());
    expect($version->signatures()->count())->toBe(0);

    $tenant->forceFill(['email_verified_at' => '2027-02-09 15:00:00'])->save();
    app('auth')->forgetGuards();
    $this->postJson($path, ['password' => 'errada', 'accepted' => true])->assertUnprocessable();
    $this->postJson($path, ['password' => Rental::PASSWORD, 'accepted' => true])
        ->assertCreated()
        ->assertJsonPath('data.version.signatures.0.role', 'tenant');

    expect($version->signatures()->sole()->email_verified_at->toDateTimeString())->toBe('2027-02-09 15:00:00');
    $this->postJson("/api/v1/leases/{$version->lease_id}/versions/9/signatures", ['password' => Rental::PASSWORD, 'accepted' => true])->assertNotFound();
});

test('token revogado responde 401, e só o aparelho escolhido sai', function (): void {
    people();
    $first = signIn()->json();
    $second = signIn()->json();

    $this->withToken($first['token'])->deleteJson("/api/v1/devices/{$second['data']['id']}")->assertNoContent();

    app('auth')->forgetGuards();
    expectExample('error-unauthenticated', $this->withToken($second['token'])->getJson('/api/v1/me')->assertUnauthorized());
    app('auth')->forgetGuards();
    $this->withToken($first['token'])->getJson('/api/v1/me')->assertOk();
});

test('token vence em 90 dias', function (): void {
    people();
    $token = signIn()->json('token');

    $this->travel(91)->days();
    $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
});

test('entrar pela API tem limite de tentativas e não conta se o e-mail existe', function (): void {
    people();
    $wrong = fn (string $email): TestResponse => $this->postJson('/api/v1/auth/token', [
        'email' => $email, 'password' => 'errada', 'device_name' => 'Celular', 'platform' => 'ios',
    ]);

    expect($wrong('locatario@example.com')->assertUnprocessable()->json())->toBe($wrong('ninguem@example.com')->assertUnprocessable()->json());
    foreach (range(1, 4) as $attempt) {
        $wrong('locatario@example.com')->assertUnprocessable();
    }
    $wrong('locatario@example.com')->assertTooManyRequests();
});
