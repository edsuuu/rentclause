<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\PaymentException;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\FakeCharge;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Billing\AmountDue;
use App\Services\Billing\CancelCharge;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\StartPayment;
use App\Services\Documents\ReceiptPdf;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    $this->lease = Rental::withLateFees();
    $this->charge = $this->lease->charges()->sole();
    $this->landlord = $this->lease->landlord()->sole();
});

function byHand(Charge $charge, int $amountCents, User $author, ?string $paidOn = null, string $reason = 'Recebido em dinheiro'): Payment
{
    return app(RecordManualPayment::class)->record($charge, $amountCents, BusinessClock::dayOf(BusinessClock::noonOf($paidOn ?? BusinessClock::today()->toDateString())), $reason, $author);
}

test('parcial em três pagamentos fecha no centavo, com três recibos e três avisos', function (): void {
    BusinessClock::fix('2027-02-15 10:00');
    foreach ([50_000, 80_000] as $partCents) {
        app(PaymentSync::class)->syncProviderPayment(Rental::payAtBank($this->charge, $partCents));
        expect($this->charge->refresh()->status)->toBe(ChargeStatus::Open);
    }
    app(PaymentSync::class)->syncProviderPayment(Rental::payAtBank($this->charge));

    $payments = $this->charge->payments()->get();
    expect($payments->pluck('amount_cents')->all())->toBe([50_000, 80_000, 59_316])
        ->and($payments->first()->allocation())->toEqual(new PaymentAllocation(45_684, 3_700, 616))
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and($this->charge->settled_cents)->toBe(185_000)
        ->and(Receipt::query()->orderBy('number')->pluck('number')->all())->toBe([1, 2, 3])
        ->and(Notice::query()->pluck('dedupe_key')->sort()->values()->all())
        ->toBe($payments->map(fn (Payment $payment): string => "payment:{$payment->id}:received")->sort()->values()->all());
});

test('os juros depois de um parcial contam só sobre o que sobrou', function (): void {
    BusinessClock::fix('2027-02-15 10:00');
    byHand($this->charge, 104_316, $this->landlord);
    BusinessClock::fix('2027-03-17 10:00');

    // Sobraram 85.000 de principal; 30 dias a 1% ao mês dão 850. Os 616,67 dos 10 dias já tinham pago 616.
    expect(app(AmountDue::class)->on($this->charge->refresh()))->toEqual(new PaymentAllocation(85_000, 0, 850));
});

test('o parcial emitido pelo locador substitui a emissão ativa e não pode chegar ao total', function (): void {
    $start = app(StartPayment::class);
    $full = $start->start($this->charge);
    $partial = $start->start($this->charge, 60_000);

    expect($partial->amount_cents)->toBe(60_000)
        ->and($full->refresh()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and($full->cancel_pending_since)->toBeNull()
        ->and(FakeCharge::query()->findOrFail($full->provider_payment_id)->status)->toBe(PaymentRequestStatus::Canceled)
        ->and($start->start($this->charge)->id)->toBe($partial->id)
        ->and(fn () => $start->start($this->charge, 185_000))->toThrow(PaymentException::class)
        ->and(fn () => $start->start($this->charge, 0))->toThrow(PaymentException::class)
        ->and(PaymentRequest::query()->whereNotNull('open_charge_id')->sole()->id)->toBe($partial->id);
});

test('baixa manual guarda motivo, autor e hora, e cancela o Pix aberto', function (): void {
    $open = app(StartPayment::class)->start($this->charge);
    BusinessClock::fix('2027-02-20 10:00');
    $payment = byHand($this->charge, 185_000, $this->landlord, '2027-02-05', '  Transferência no dia do vencimento  ');

    expect($payment->reason)->toBe('Transferência no dia do vencimento')
        ->and($payment->recorded_by_id)->toBe($this->landlord->id)
        ->and($payment->created_at)->not->toBeNull()
        ->and(BusinessClock::dayOf($payment->paid_at)->toDateString())->toBe('2027-02-05')
        ->and($payment->fine_cents + $payment->interest_cents)->toBe(0)
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid)
        ->and($payment->receipt()->sole()->number)->toBe(1)
        ->and($open->refresh()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and(app(FakeGateway::class)->pay((string) $open->provider_payment_id))->toBeFalse();
});

test('baixa manual recusa motivo vazio, data futura, valor zero e valor maior que o devido', function (): void {
    expect(fn () => byHand($this->charge, 185_000, $this->landlord, reason: '  '))->toThrow(PaymentException::class, 'motivo')
        ->and(fn () => byHand($this->charge, 185_000, $this->landlord, '2027-01-11'))->toThrow(PaymentException::class, 'futuro')
        ->and(fn () => byHand($this->charge, 0, $this->landlord))->toThrow(PaymentException::class)
        ->and(fn () => byHand($this->charge, 185_001, $this->landlord))->toThrow(PaymentException::class, 'maior')
        ->and(Payment::query()->count())->toBe(0);

    byHand($this->charge, 185_000, $this->landlord);
    expect(fn () => byHand($this->charge, 1, $this->landlord))->toThrow(PaymentException::class, 'aberto');
});

test('Pix antigo pago depois da baixa manual vira excedente, sem segundo abatimento', function (): void {
    $gateway = FlakyGateway::install();
    $gateway->cancelFailures = 1;
    $open = app(StartPayment::class)->start($this->charge);
    byHand($this->charge, 185_000, $this->landlord);
    expect($open->refresh()->cancel_pending_since)->not->toBeNull();

    // O provedor não cancelou, e o locatário pagou o Pix que tinha no aplicativo do banco.
    expect(app(FakeGateway::class)->pay((string) $open->provider_payment_id))->toBeTrue();
    app(PaymentSync::class)->syncProviderPayment((string) $open->provider_payment_id);

    expect($this->charge->payments()->reorder('id', 'desc')->firstOrFail()->allocation())->toEqual(new PaymentAllocation(excessCents: 185_000))
        ->and($this->charge->refresh()->settled_cents)->toBe(185_000)
        ->and($this->charge->status)->toBe(ChargeStatus::Paid)
        ->and($open->refresh()->status)->toBe(PaymentRequestStatus::Paid)
        ->and($open->cancel_pending_since)->toBeNull();
});

test('pagamento maior que o emitido é recusado no simulado e vira excedente se o provedor real aceitar', function (): void {
    $paymentId = (string) app(StartPayment::class)->start($this->charge)->provider_payment_id;
    expect(app(FakeGateway::class)->pay($paymentId, 185_001))->toBeFalse()
        ->and(app(FakeGateway::class)->pay($paymentId))->toBeTrue();

    FakeCharge::query()->whereKey($paymentId)->update(['paid_cents' => 190_000]);
    app(PaymentSync::class)->syncProviderPayment($paymentId);

    expect($this->charge->payments()->sole()->excess_cents)->toBe(5_000)
        ->and($this->charge->refresh()->settled_cents)->toBe(185_000);
});

test('boleto pago no vencimento e avisado dois dias depois não é atraso', function (): void {
    BusinessClock::fix('2027-02-05 18:00');
    $paymentId = Rental::payAtBank($this->charge);
    BusinessClock::fix('2027-02-07 09:00');
    app(PaymentSync::class)->syncProviderPayment($paymentId);

    expect($this->charge->payments()->sole()->allocation())->toEqual(new PaymentAllocation(185_000))
        ->and($this->charge->refresh()->status)->toBe(ChargeStatus::Paid);
});

test('pagamento de menos deixa a multa e os juros como falta', function (): void {
    BusinessClock::fix('2027-02-15 10:00');
    $paymentId = (string) app(StartPayment::class)->start($this->charge)->provider_payment_id;
    app(FakeGateway::class)->pay($paymentId, 185_000);
    app(PaymentSync::class)->syncProviderPayment($paymentId);

    expect($this->charge->refresh()->status)->toBe(ChargeStatus::Open)
        ->and(app(AmountDue::class)->on($this->charge))->toEqual(new PaymentAllocation(4_316));
});

test('cancelar a cobrança cancela a emissão, e o que já recebeu precisa de estorno antes', function (): void {
    $open = app(StartPayment::class)->start($this->charge);
    $canceled = app(CancelCharge::class)->cancel($this->charge, 'Cobrança em dobro', $this->landlord);

    expect($canceled->status)->toBe(ChargeStatus::Canceled)
        ->and($canceled->cancel_reason)->toBe('Cobrança em dobro')
        ->and($canceled->canceled_by_id)->toBe($this->landlord->id)
        ->and($open->refresh()->status)->toBe(PaymentRequestStatus::Canceled)
        ->and(fn () => app(StartPayment::class)->start($canceled))->toThrow(PaymentException::class)
        ->and(fn () => app(CancelCharge::class)->cancel($canceled, 'De novo', $this->landlord))->toThrow(PaymentException::class);

    $other = Rental::withLateFees(landlord: $this->landlord)->charges()->sole();
    byHand($other, 100, $this->landlord);
    expect(fn () => app(CancelCharge::class)->cancel($other, 'Engano', $this->landlord))->toThrow(PaymentException::class, 'Estorne');
});

test('o boleto simulado traz a linha digitável com a palavra SIMULADO', function (): void {
    expect(app(StartPayment::class)->start($this->charge)->digitable_line)->toMatch('/^SIMULADO \d{47}$/')->toEndWith('0000185000');
});

test('o recibo continua dos números que existiam antes do contador', function (): void {
    byHand($this->charge, 100, $this->landlord);
    Receipt::query()->update(['number' => 7]);
    DB::table('receipt_counters')->delete();

    expect(byHand($this->charge, 100, $this->landlord)->receipt()->sole()->number)->toBe(8)
        ->and(byHand($this->charge, 100, $this->landlord)->receipt()->sole()->number)->toBe(9);
});

test('o recibo separa juros, multa e o que abateu dos itens', function (): void {
    BusinessClock::fix('2027-02-15 10:00');
    $receipt = byHand($this->charge, 50_000, $this->landlord)->receipt()->sole();
    $html = '';
    view()->composer('pdf.receipt', function ($view) use (&$html): void {
        $html = json_encode($view->getData()['parts'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    });

    expect(app(ReceiptPdf::class)->render($receipt))->toStartWith('%PDF-')
        ->and($html)->toContain('Juros por atraso","amount":"R$ 6,16')->toContain('R$ 37,00')->toContain('R$ 456,84');
});
