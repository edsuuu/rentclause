<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\FakeCharge;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
});

function charge(): Charge
{
    return Rental::active()->charges()->sole();
}

function start(Charge $charge): PaymentRequest
{
    return app(StartPayment::class)->start($charge);
}

function deliver(Request $notice): TestResponse
{
    return test()->call('POST', $notice->getRequestUri(), server: $notice->server->all(), content: $notice->getContent());
}

test('abrir a cobrança de novo reaproveita a emissão ativa', function (): void {
    $gateway = FlakyGateway::install();
    $charge = charge();
    $first = start($charge);

    expect($first->status)->toBe(PaymentRequestStatus::Active)
        ->and($first->pix_code)->toStartWith('000201')
        ->and($first->expires_on->toDateString())->toBe('2027-02-05')
        ->and(start($charge)->id)->toBe($first->id)
        ->and($gateway->creations)->toBe(1);
});

test('tempo esgotado depois de criar: a nova tentativa acha pela referência e não cria a segunda', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->timeoutsAfterCreate = 1;
    $charge = charge();

    expect(fn () => start($charge))->toThrow(GatewayException::class)
        ->and(PaymentRequest::query()->sole()->status)->toBe(PaymentRequestStatus::Reserved)
        ->and(start($charge)->status)->toBe(PaymentRequestStatus::Reserved);

    $this->travel(31)->seconds();
    $paymentRequest = start($charge);

    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Active)
        ->and($paymentRequest->attempts)->toBe(2)
        ->and($gateway->creations)->toBe(1)
        ->and(FakeCharge::query()->count())->toBe(1)
        ->and(PaymentRequest::query()->count())->toBe(1);
});

test('tempo esgotado antes de criar: a nova tentativa cria uma', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->timeoutsBeforeCreate = 1;
    $charge = charge();

    expect(fn () => start($charge))->toThrow(GatewayException::class);
    $this->travel(31)->seconds();

    expect(start($charge)->status)->toBe(PaymentRequestStatus::Active)
        ->and($gateway->creations)->toBe(1)
        ->and(PaymentRequest::query()->count())->toBe(1);
});

test('emissão vencida dá lugar a outra', function (): void {
    $charge = charge();
    $first = start($charge);
    BusinessClock::fix('2027-02-06 09:00');
    $second = start($charge);

    expect($second->id)->not->toBe($first->id)
        ->and($first->refresh()->status)->toBe(PaymentRequestStatus::Expired)
        ->and($second->expires_on->toDateString())->toBe('2027-02-06')
        ->and($second->isUsable())->toBeTrue();
});

test('cobrança paga no meio da abertura não ganha outro Pix', function (): void {
    $gateway = FlakyGateway::install();
    $charge = charge();
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'payment_requests')) {
            Charge::query()->update(['status' => ChargeStatus::Paid]);
        }
    });

    expect(fn () => start($charge))->toThrow(PaymentException::class)
        ->and($gateway->creations)->toBe(0)
        ->and(PaymentRequest::query()->count())->toBe(0);
});

test('o aviso assinado dá a baixa e emite o recibo, e repetido não faz nada', function (): void {
    $charge = charge();
    $paymentId = (string) start($charge)->provider_payment_id;
    $gateway = app(FakeGateway::class);
    expect($gateway->pay($paymentId))->toBeTrue();

    deliver($gateway->signedNotice($paymentId, 'evento-1'))->assertOk();
    deliver($gateway->signedNotice($paymentId, 'evento-1'))->assertOk();
    deliver($gateway->signedNotice($paymentId, 'evento-2'))->assertOk();

    $payment = Payment::query()->sole();
    expect($charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and($payment->amount_cents)->toBe(185_000)
        ->and($payment->paid_at->toDateTimeString())->toBe('2027-01-10 12:00:00')
        ->and(Receipt::query()->sole()->number)->toBe(1)
        ->and(PaymentRequest::query()->sole()->open_charge_id)->toBeNull()
        ->and(fn () => start($charge))->toThrow(PaymentException::class);
});

test('aviso sem pagamento no provedor não dá baixa: vale a releitura', function (): void {
    $charge = charge();
    $paymentId = (string) start($charge)->provider_payment_id;

    deliver(app(FakeGateway::class)->signedNotice($paymentId, 'evento-1'))->assertOk();

    expect($charge->refresh()->status)->toBe(ChargeStatus::Open)->and(Payment::query()->count())->toBe(0);
});

test('assinatura errada, corpo trocado e aviso vencido são recusados', function (): void {
    $paymentId = (string) start(charge())->provider_payment_id;
    $gateway = app(FakeGateway::class);
    $gateway->pay($paymentId);

    $wrongSignature = $gateway->signedNotice($paymentId, 'evento-1');
    $wrongSignature->server->set('HTTP_X_RENTCLAUSE_SIGNATURE', str_repeat('0', 64));
    deliver($wrongSignature)->assertUnauthorized();

    $notice = $gateway->signedNotice($paymentId, 'evento-2');
    test()->call('POST', $notice->getRequestUri(), server: $notice->server->all(), content: '{"event_id":"outro","payment_id":"outro"}')->assertUnauthorized();

    $expired = $gateway->signedNotice($paymentId, 'evento-3');
    $this->travel(301)->seconds();
    deliver($expired)->assertUnauthorized();

    expect(Payment::query()->count())->toBe(0)->and(PaymentEvent::query()->count())->toBe(0);
});

test('se a releitura falha, responde 5xx e o reenvio conclui', function (): void {
    $flakyGateway = FlakyGateway::install();
    $paymentId = (string) start(charge())->provider_payment_id;
    $gateway = app(FakeGateway::class);
    $gateway->pay($paymentId);
    $flakyGateway->findFailures = 1;

    deliver($gateway->signedNotice($paymentId, 'evento-1'))->assertServiceUnavailable();
    expect(Payment::query()->count())->toBe(0)->and(PaymentEvent::query()->sole()->processed_at)->toBeNull();

    deliver($gateway->signedNotice($paymentId, 'evento-1'))->assertOk();
    expect(Payment::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(1)
        ->and(PaymentEvent::query()->sole()->processed_at)->not->toBeNull();
});

test('o recibo numera por locador', function (): void {
    $landlord = Rental::user();
    $numbers = array_map(fn (): int => Rental::pay(Rental::active(landlord: $landlord)->charges()->sole())->number, [1, 2]);

    expect($numbers)->toBe([1, 2])->and(Rental::pay(charge())->number)->toBe(1);
});
