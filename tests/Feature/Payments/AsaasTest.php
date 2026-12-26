<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\PaymentRequestStatus;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Models\Refund;
use App\Models\User;
use App\Services\Billing\ConnectPaymentAccount;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Rental;

/*
 * O Asaas de mentira: respostas de tests/Fixtures/asaas, montadas pela documentação. Nada aqui prova o
 * comportamento de uma conta de verdade.
 */

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    config([
        'rentclause.payment.provider' => 'asaas',
        'rentclause.payment.asaas.url' => 'https://asaas.example/v3',
        'rentclause.payment.asaas.user_agent' => 'rentclause-teste',
    ]);
    $lease = Rental::withLateFees();
    $this->charge = $lease->charges()->sole();
    $this->landlord = $lease->landlord()->sole();
    $this->webhookToken = app(ConnectPaymentAccount::class)->connect($this->landlord, 'chave-ficticia-de-teste');
    BusinessClock::fix('2027-02-15 10:00');

    $this->asaas = (object) ['payment' => 'payment-pending', 'isListed' => false, 'timeouts' => 0, 'creations' => 0, 'refusals' => []];
    Http::preventStrayRequests();
    Http::fake(function (ClientRequest $request) {
        $path = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);
        $this->asaas->creations += $path === 'POST /v3/payments' ? 1 : 0;
        if ($this->asaas->timeouts > 0 && $path === 'POST /v3/payments') {
            $this->asaas->timeouts--;
            $this->asaas->isListed = true;

            throw new ConnectionException('Tempo esgotado.');
        }

        if (in_array($path, $this->asaas->refusals, true)) {
            return Http::response(asaasFixture('error-refund'), 400);
        }

        return match ($path) {
            'GET /v3/customers' => Http::response(asaasFixture('list-empty')),
            'POST /v3/customers' => Http::response(asaasFixture('customer')),
            'GET /v3/payments' => Http::response($this->asaas->isListed
                ? str_replace('[]', '['.asaasFixture($this->asaas->payment).']', asaasFixture('list-empty'))
                : asaasFixture('list-empty')),
            'POST /v3/payments', 'GET /v3/payments/pay_exemplo0001' => Http::response(asaasFixture($this->asaas->payment)),
            'GET /v3/payments/pay_exemplo0001/pixQrCode' => Http::response(asaasFixture('pix-qr-code')),
            'GET /v3/payments/pay_exemplo0001/identificationField' => Http::response(asaasFixture('identification-field')),
            'DELETE /v3/payments/pay_exemplo0001' => Http::response('{"deleted":true,"id":"pay_exemplo0001"}'),
            'POST /v3/payments/pay_exemplo0001/refund' => Http::response(asaasFixture('payment-refunded')),
        };
    });
});

/**
 * A resposta gravada, com a referência da emissão e a do estorno que estão no banco.
 */
function asaasFixture(string $name): string
{
    return strtr((string) file_get_contents(base_path("tests/Fixtures/asaas/{$name}.json")), [
        'REFERENCIA_DO_ESTORNO' => (string) Refund::query()->value('reference'),
        'REFERENCIA' => (string) PaymentRequest::query()->orderByDesc('id')->value('external_reference'),
    ]);
}

function asaasNotice(string $token, ?string $body = null): TestResponse
{
    return test()->call('POST', '/webhooks/pagamentos', server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ASAAS_ACCESS_TOKEN' => $token,
    ], content: $body ?? asaasFixture('webhook-received'));
}

/**
 * @return array<int, string>
 */
function asaasCalls(string $method, string $path): array
{
    return Http::recorded(fn (ClientRequest $request): bool => $request->method() === $method && parse_url($request->url(), PHP_URL_PATH) === "/v3{$path}")
        ->map(fn (array $pair): string => $pair[0]->body())->values()->all();
}

function payOnAsaas(Charge $charge, string $token): Payment
{
    app(StartPayment::class)->start($charge);
    test()->asaas->payment = 'payment-received';
    asaasNotice($token)->assertOk();

    return $charge->payments()->sole();
}

test('cria a cobrança no valor do dia, sem multa nem juros, e traz Pix e linha digitável', function (): void {
    $paymentRequest = app(StartPayment::class)->start($this->charge);

    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Active)
        ->and($paymentRequest->provider)->toBe('asaas')
        ->and($paymentRequest->amount_cents)->toBe(189_316)
        ->and($paymentRequest->pix_code)->toStartWith('000201')
        ->and($paymentRequest->digitable_line)->toHaveLength(47);

    [$body] = asaasCalls('POST', '/payments');
    expect($body)->toStartWith('{"value":1893.16,')
        ->and(json_decode($body, true))->toMatchArray([
            'customer' => 'cus_exemplo0001', 'billingType' => 'BOLETO', 'dueDate' => '2027-02-15',
            'daysAfterDueDateToRegistrationCancellation' => 0, 'externalReference' => $paymentRequest->external_reference,
        ])->not->toHaveKeys(['fine', 'interest']);
    expect(json_decode(asaasCalls('POST', '/customers')[0], true))->toMatchArray(['notificationDisabled' => true]);
    Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('access_token', 'chave-ficticia-de-teste') && $request->hasHeader('User-Agent', 'rentclause-teste'));
});

test('depois de um timeout, procura pela referência e não cria a segunda', function (): void {
    $this->asaas->timeouts = 1;
    expect(fn () => app(StartPayment::class)->start($this->charge))->toThrow(GatewayException::class);

    $this->travel(61)->seconds();
    $paymentRequest = app(StartPayment::class)->start($this->charge);

    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Active)
        ->and($paymentRequest->pix_code)->not->toBeNull()
        ->and($this->asaas->creations)->toBe(1);
});

test('todas as chamadas de uma emissão cabem no prazo da reserva', function (): void {
    $this->asaas->timeouts = 1;
    expect(fn () => app(StartPayment::class)->start($this->charge))->toThrow(GatewayException::class);
    $this->asaas->isListed = false;
    $callsBefore = Http::recorded()->count();
    $this->travel(61)->seconds();
    app(StartPayment::class)->start($this->charge);

    $calls = Http::recorded()->count() - $callsBefore;
    expect($calls)->toBe(6)
        ->and($calls * config('rentclause.payment.asaas.timeout_seconds'))->toBeLessThan(config('rentclause.payment.reservation_seconds'));
});

test('o aviso com o token certo dá a baixa pela data em que o cliente pagou, e repetido não relê', function (): void {
    $payment = payOnAsaas($this->charge, $this->webhookToken);
    asaasNotice($this->webhookToken)->assertOk();

    expect($payment->allocation())->toEqual(new PaymentAllocation(185_000, 3_700, 616))
        ->and(BusinessClock::dayOf($payment->paid_at)->toDateString())->toBe('2027-02-15')
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(PaymentEvent::query()->sole()->processed_at)->not->toBeNull()
        ->and(asaasCalls('GET', '/payments/pay_exemplo0001'))->toHaveCount(1);
});

test('token errado, vazio ou corpo quebrado é recusado sem consultar o Asaas', function (): void {
    app(StartPayment::class)->start($this->charge);
    asaasNotice('outro-token')->assertUnauthorized();
    asaasNotice('')->assertUnauthorized();
    asaasNotice($this->webhookToken, '{')->assertUnauthorized();
    asaasNotice($this->webhookToken, '{"id":"evt_1","event":"TRANSFER_CREATED","transfer":{"id":"x"}}')->assertOk();

    expect(PaymentEvent::query()->count())->toBe(0)->and(asaasCalls('GET', '/payments/pay_exemplo0001'))->toBe([]);
});

test('um locador não dá baixa na cobrança de outro copiando a referência', function (): void {
    app(StartPayment::class)->start($this->charge);
    $this->asaas->payment = 'payment-received';
    $otherToken = app(ConnectPaymentAccount::class)->connect(Rental::user('Outro locador'), 'outra-chave-ficticia');

    asaasNotice($otherToken)->assertOk();
    expect(Payment::query()->count())->toBe(0)->and($this->charge->refresh()->status)->toBe(ChargeStatus::Open);
});

test('a baixa manual cancela no Asaas, e repetir o que já caiu não é erro', function (): void {
    $this->asaas->refusals = ['DELETE /v3/payments/pay_exemplo0001'];
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    app(RecordManualPayment::class)->record($this->charge, 189_316, BusinessClock::today(), 'Dinheiro', $this->landlord);
    expect($paymentRequest->refresh()->cancel_pending_since)->not->toBeNull();

    $this->asaas->payment = 'payment-deleted';
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect($paymentRequest->refresh()->cancel_pending_since)->toBeNull()
        ->and(asaasCalls('DELETE', '/payments/pay_exemplo0001'))->toHaveCount(1);
});

test('estorna em reais sem perder centavo, e o repetido na leitura não conta de novo', function (): void {
    $payment = payOnAsaas($this->charge, $this->webhookToken);
    $refund = app(RefundPayment::class)->refund($payment, 20_050, 'Combinado', $this->landlord);

    expect($refund->status)->toBe(RefundStatus::Done)
        ->and(asaasCalls('POST', '/payments/pay_exemplo0001/refund')[0])->toStartWith('{"value":200.50,');

    $this->asaas->payment = 'payment-refunded';
    asaasNotice($this->webhookToken, '{"id":"evt_2","event":"PAYMENT_PARTIALLY_REFUNDED","payment":{"id":"pay_exemplo0001"}}')->assertOk();
    expect(Refund::query()->count())->toBe(1)->and($payment->refresh()->refunded_cents)->toBe(20_050);
});

test('estorno recusado, como o de boleto, libera o valor', function (): void {
    $payment = payOnAsaas($this->charge, $this->webhookToken);
    $this->asaas->refusals = ['POST /v3/payments/pay_exemplo0001/refund'];

    expect(fn () => app(RefundPayment::class)->refund($payment, 20_050, 'Combinado', $this->landlord))->toThrow(PaymentException::class, 'recusou')
        ->and($payment->refresh()->refunded_cents)->toBe(0);
});

test('conta sem chave Pix ainda recebe por boleto, e locador sem conta não emite', function (): void {
    $this->asaas->refusals = ['GET /v3/payments/pay_exemplo0001/pixQrCode'];
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    expect($paymentRequest->pix_code)->toBeNull()->and($paymentRequest->digitable_line)->not->toBeNull();

    $other = Rental::active()->charges()->firstOrFail();
    expect(fn () => app(StartPayment::class)->start($other))->toThrow(PaymentException::class, 'conta');
});

test('a chave fica cifrada no banco, e o token do aviso só em hash', function (): void {
    $row = (array) DB::table('payment_accounts')->sole();

    expect(json_encode($row))->not->toContain('chave-ficticia-de-teste')->not->toContain($this->webhookToken)
        ->and(PaymentAccount::query()->sole()->api_key)->toBe('chave-ficticia-de-teste')
        ->and(json_encode(PaymentAccount::query()->sole()))->not->toContain('chave-ficticia')
        ->and(fn () => app(ConnectPaymentAccount::class)->connect($this->landlord, "com\nquebra"))->toThrow(PaymentException::class);
});

test('o log guarda a chamada sem chave, CPF, nome nem e-mail', function (): void {
    $path = storage_path('framework/testing/asaas-'.getmypid().'.log');
    config(['logging.channels.payments.driver' => 'single', 'logging.channels.payments.path' => $path, 'logging.channels.payments.level' => 'debug']);
    Log::forgetChannel('payments');

    try {
        $this->asaas->timeouts = 1;
        expect(fn () => app(StartPayment::class)->start($this->charge))->toThrow(GatewayException::class);
        $this->travel(61)->seconds();
        app(StartPayment::class)->start($this->charge);
        $log = (string) file_get_contents($path);
    } finally {
        Log::forgetChannel('payments');
        @unlink($path);
    }

    /** @var User $tenant */
    $tenant = $this->charge->lease()->sole()->tenant()->sole();
    expect($log)->toContain('[INFO] chamada ao Asaas')->toContain('/payments')->toContain('189316')->toContain('[ERRO] o Asaas não respondeu')
        ->not->toContain('chave-ficticia-de-teste')
        ->not->toContain((string) $tenant->cpf)
        ->not->toContain($tenant->name)
        ->not->toContain($tenant->email)
        ->not->toContain('00000000191')
        ->not->toContain('pessoa@example.com')
        ->not->toContain('000201010212');
});
