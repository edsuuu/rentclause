<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\PaymentRequestStatus;
use App\Domain\RefundMethod;
use App\Domain\RefundStatus;
use App\Exceptions\PaymentException;
use App\Models\FakeCharge;
use App\Models\FakeRefund;
use App\Models\Receipt;
use App\Models\Refund;
use App\Services\Billing\AmountDue;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\ReconcilePayments;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Services\Documents\ReceiptPdf;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    $lease = Rental::withLateFees();
    $this->charge = $lease->charges()->sole();
    $this->landlord = $lease->landlord()->sole();
});

test('estorno parcial reabre a cobrança pelo valor devolvido, e o recibo fica marcado', function (): void {
    $receipt = Rental::pay($this->charge);
    $payment = $receipt->payment()->sole();
    $refund = app(RefundPayment::class)->refund($payment, 35_000, 'Desconto combinado depois', $this->landlord);

    expect($refund->status)->toBe(RefundStatus::Done)
        ->and($refund->author_id)->toBe($this->landlord->id)
        ->and($payment->refresh()->refunded_cents)->toBe(35_000)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Open)
        ->and($this->charge->settled_cents)->toBe(150_000)
        ->and(app(AmountDue::class)->on($this->charge)->totalCents())->toBe(35_000)
        ->and(app(StartPayment::class)->start($this->charge)->amount_cents)->toBe(35_000)
        ->and(Receipt::query()->count())->toBe(1);

    $data = [];
    view()->composer('pdf.receipt', function ($view) use (&$data): void {
        $data = $view->getData();
    });
    app(ReceiptPdf::class)->render($receipt);
    expect($data['refunds'])->toBe([['amount' => 'R$ 350,00', 'refundedOn' => '10/01/2027']])->and($data['isFullyRefunded'])->toBeFalse();

    app(RefundPayment::class)->refund($payment, 150_000, 'O resto', $this->landlord);
    app(ReceiptPdf::class)->render($receipt);
    expect($data['isFullyRefunded'])->toBeTrue()
        ->and($this->charge->refresh()->settled_cents)->toBe(0)
        ->and(fn () => app(RefundPayment::class)->refund($payment, 1, 'Um centavo a mais', $this->landlord))->toThrow(PaymentException::class, 'passa');
});

test('estorno total do pago em atraso reabre principal, multa e juros', function (): void {
    BusinessClock::fix('2027-02-15 10:00');
    $payment = Rental::pay($this->charge)->payment()->sole();
    app(RefundPayment::class)->refund($payment, $payment->amount_cents, 'Pago na conta errada', $this->landlord);

    expect(app(AmountDue::class)->on($this->charge->refresh()))->toEqual(new PaymentAllocation(185_000, 3_700, 616))
        ->and($this->charge->status)->toBe(ChargeStatus::Open);
});

test('o excedente é devolvido primeiro e não reabre a cobrança', function (): void {
    $paymentId = Rental::payAtBank($this->charge);
    FakeCharge::query()->whereKey($paymentId)->update(['paid_cents' => 190_000]);
    app(PaymentSync::class)->syncProviderPayment($paymentId);
    $payment = $this->charge->payments()->sole();

    expect(app(RefundPayment::class)->refund($payment, 5_000, 'Pago a mais', $this->landlord)->excess_cents)->toBe(5_000)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid);

    app(RefundPayment::class)->refund($payment, 1_000, 'Engano', $this->landlord);
    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Open)->and($this->charge->settled_cents)->toBe(184_000);
});

test('baixa manual só tem devolução registrada à mão', function (): void {
    $payment = app(RecordManualPayment::class)->record($this->charge, 185_000, BusinessClock::today(), 'Dinheiro', $this->landlord);
    $refund = app(RefundPayment::class)->refund($payment, 185_000, 'Devolvido em dinheiro', $this->landlord);

    expect($refund->method)->toBe(RefundMethod::Manual)
        ->and($refund->status)->toBe(RefundStatus::Done)
        ->and(FakeRefund::query()->count())->toBe(0)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Open);
});

test('provedor que recusa libera o valor, e a devolução por fora pode ser registrada', function (): void {
    $gateway = FlakyGateway::install();
    $payment = Rental::pay($this->charge)->payment()->sole();
    $gateway->refundRefusals = 1;

    expect(fn () => app(RefundPayment::class)->refund($payment, 185_000, 'Desistência', $this->landlord))->toThrow(PaymentException::class, 'recusou')
        ->and($payment->refresh()->refunded_cents)->toBe(0)
        ->and(Refund::query()->sole()->status)->toBe(RefundStatus::Failed)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid);

    app(RefundPayment::class)->refund($payment, 185_000, 'Devolvido por transferência', $this->landlord, RefundMethod::Manual);
    expect($payment->refresh()->refunded_cents)->toBe(185_000)->and($this->charge->refresh()->status)->toBe(ChargeStatus::Open);
});

test('estorno sem resposta fica pendente, ocupa o limite e a conciliação descobre o que houve', function (bool $happened): void {
    $gateway = FlakyGateway::install();
    $payment = Rental::pay($this->charge)->payment()->sole();
    $gateway->{$happened ? 'timeoutsAfterRefund' : 'timeoutsBeforeRefund'} = 1;

    expect(app(RefundPayment::class)->refund($payment, 185_000, 'Desistência', $this->landlord)->status)->toBe(RefundStatus::Pending)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and(fn () => app(RefundPayment::class)->refund($payment, 1, 'De novo', $this->landlord))->toThrow(PaymentException::class);

    $this->travel(61)->seconds();
    expect(app(ReconcilePayments::class)->run())->toBe(['checked' => 1, 'failed' => 0])
        ->and(Refund::query()->sole()->status)->toBe($happened ? RefundStatus::Done : RefundStatus::Failed)
        ->and($payment->refresh()->refunded_cents)->toBe($happened ? 185_000 : 0)
        ->and($this->charge->refresh()->status)->toBe($happened ? ChargeStatus::Open : ChargeStatus::Paid);
})->with(['aconteceu' => [true], 'não aconteceu' => [false]]);

test('estorno feito direto no provedor entra uma vez, pelo aviso', function (): void {
    $payment = Rental::pay($this->charge)->payment()->sole();
    FakeCharge::query()->whereKey($payment->provider_payment_id)->update(['refunded_cents' => 20_000]);
    FakeRefund::query()->create(['fake_charge_id' => $payment->provider_payment_id, 'reference' => 'painel-1', 'amount_cents' => 20_000, 'refunded_at' => BusinessClock::now()]);

    app(PaymentSync::class)->syncProviderPayment((string) $payment->provider_payment_id);
    app(PaymentSync::class)->syncProviderPayment((string) $payment->provider_payment_id);

    expect(Refund::query()->sole()->author_id)->toBeNull()
        ->and($this->charge->refresh()->settled_cents)->toBe(165_000);
});

test('estorno com emissão aberta derruba a emissão, que ficou com o valor antigo', function (): void {
    app(PaymentSync::class)->syncProviderPayment(Rental::payAtBank($this->charge, 85_000));
    $open = app(StartPayment::class)->start($this->charge);
    expect($open->amount_cents)->toBe(100_000);

    app(RefundPayment::class)->refund($this->charge->payments()->sole(), 85_000, 'Engano', $this->landlord);

    expect($open->refresh()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and(app(StartPayment::class)->start($this->charge)->amount_cents)->toBe(185_000);
});
