<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Gateways\FakeGateway;
use App\Models\FakeCharge;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    $this->lease = Rental::withLateFees();
    $this->charge = $this->lease->charges()->sole();
});

test('aviso derrubado: a conciliação acha o pagamento, e rodar de novo não repete', function (): void {
    config(['rentclause.payment.fake.notices' => 'dropped']);
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    $this->post("/simulador/{$paymentRequest->provider_payment_id}/pagar")->assertRedirect();
    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Open);

    $this->artisan('payments:reconcile')->expectsOutput('Conferidos: 1. Com falha: 0.')->assertSuccessful();
    $this->artisan('payments:reconcile')->expectsOutput('Conferidos: 0. Com falha: 0.')->assertSuccessful();

    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)->and(Receipt::query()->count())->toBe(1);
});

test('avisos fora de ordem dão uma baixa só', function (): void {
    config(['rentclause.payment.fake.notices' => 'out-of-order']);
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    $this->post("/simulador/{$paymentRequest->provider_payment_id}/pagar")->assertRedirect()->assertSessionHasNoErrors();

    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)->and(Receipt::query()->count())->toBe(1);
});

test('cancelamento que falhou no provedor é repetido', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->cancelFailures = 2;
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    app(RecordManualPayment::class)->record($this->charge, 185_000, BusinessClock::today(), 'Dinheiro', $this->lease->landlord()->sole());
    $isAlive = fn (): bool => FakeCharge::query()->sole()->status === PaymentRequestStatus::Active;

    expect($paymentRequest->refresh()->open_charge_id)->toBeNull()->and($isAlive())->toBeTrue();
    $this->artisan('payments:reconcile');
    expect($isAlive())->toBeTrue()->and($paymentRequest->refresh()->cancel_pending_since)->not->toBeNull();
    $this->artisan('payments:reconcile');
    expect($isAlive())->toBeFalse()->and($paymentRequest->refresh()->cancel_pending_since)->toBeNull();
});

test('emissão vencida que ninguém reabriu é cancelada no provedor', function (): void {
    $paymentRequest = app(StartPayment::class)->start($this->charge);
    BusinessClock::fix('2027-02-06 09:00');
    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($paymentRequest->refresh()->status)->toBe(PaymentRequestStatus::Expired)
        ->and($paymentRequest->open_charge_id)->toBeNull()
        ->and(FakeCharge::query()->sole()->status)->toBe(PaymentRequestStatus::Canceled);
});

test('emissão cancelada enquanto o provedor criava cai lá também', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->timeoutsAfterCreate = 1;
    expect(fn () => app(StartPayment::class)->start($this->charge))->toThrow(GatewayException::class);
    $gateway->cancelFailures = 1;
    app(RecordManualPayment::class)->record($this->charge, 185_000, BusinessClock::today(), 'Dinheiro', $this->lease->landlord()->sole());

    $this->travel(61)->seconds();
    $this->artisan('payments:reconcile')->assertSuccessful();

    expect(FakeCharge::query()->sole()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and(PaymentRequest::query()->sole()->cancel_pending_since)->toBeNull();
});

test('reserva cancelada que nunca chegou ao provedor deixa de ser procurada', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->timeoutsBeforeCreate = 1;
    expect(fn () => app(StartPayment::class)->start($this->charge))->toThrow(GatewayException::class);
    app(RecordManualPayment::class)->record($this->charge, 185_000, BusinessClock::today(), 'Dinheiro', $this->lease->landlord()->sole());
    expect(PaymentRequest::query()->sole()->cancel_pending_since)->not->toBeNull();

    $this->travel(61)->seconds();
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect(PaymentRequest::query()->sole()->cancel_pending_since)->toBeNull();
});

test('provedor fora do ar é contado, e a falha de uma não impede as outras', function (): void {
    $gateway = FlakyGateway::install();
    $other = Rental::withLateFees()->charges()->sole();
    app(StartPayment::class)->start($this->charge);
    app(FakeGateway::class)->pay((string) app(StartPayment::class)->start($other)->provider_payment_id);
    $gateway->findFailures = 1;

    $this->artisan('payments:reconcile')->expectsOutput('Conferidos: 1. Com falha: 1.')->assertFailed();
    expect($other->refresh()->status)->toBe(ChargeStatus::Paid);
});
