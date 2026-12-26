<?php

declare(strict_types=1);

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\RefundStatus;
use App\Exceptions\PaymentException;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\FakeCharge;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Receipt;
use App\Models\Refund;
use App\Services\Billing\AmountDue;
use App\Services\Billing\CancelCharge;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\ReconcilePayments;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\RefundPayment;
use App\Services\Billing\StartPayment;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\FlakyGateway;
use Tests\Support\Rental;

/*
 * Critério 28: carga aleatória de meses, pagamentos, parciais, estornos, baixas manuais, cancelamentos e
 * falhas do provedor. A semente é fixa, então a mesma carga se repete.
 */
test('depois de uma carga aleatória, as contas fecham', function (int $seed): void {
    Storage::fake('local');
    BusinessClock::fix('2027-01-10 09:00');
    $gateway = FlakyGateway::install();
    $random = new Randomizer(new Mt19937($seed));
    $landlords = [Rental::user('Locador A'), Rental::user('Locador B')];
    foreach (range(0, 3) as $index) {
        Rental::withLateFees(['rent_cents' => $random->getInt(80_001, 399_999), 'condo_fee_cents' => $random->getInt(0, 50_000)], $landlords[$index % 2]);
    }

    $issued = [];
    $actions = [
        'open' => function (Charge $charge) use (&$issued): void {
            $issued[] = app(StartPayment::class)->start($charge)->provider_payment_id;
        },
        'partial' => function (Charge $charge) use (&$issued, $random): void {
            $issued[] = app(StartPayment::class)->start($charge, $random->getInt(1, 150_000))->provider_payment_id;
        },
        // Paga até Pix que já devia ter saído do ar, como quem guardou o código.
        'pay' => function () use (&$issued, $random): void {
            $paymentId = empty($issued) ? null : $issued[$random->getInt(0, count($issued) - 1)];
            if (! is_null($paymentId)) {
                app(FakeGateway::class)->pay($paymentId);
                app(PaymentSync::class)->syncProviderPayment($paymentId);
            }
        },
        'manual' => fn (Charge $charge) => app(RecordManualPayment::class)->record(
            $charge, $random->getInt(1, 250_000), BusinessClock::today()->subDays($random->getInt(0, 20)), 'Dinheiro', $charge->lease()->sole()->landlord()->sole(),
        ),
        // Baixa manual e Pix antigo pagos juntos, com o cancelamento perdido no caminho.
        'crossed' => function (Charge $charge) use ($gateway): void {
            $paymentId = (string) app(StartPayment::class)->start($charge)->provider_payment_id;
            $gateway->cancelFailures = 1;
            $landlord = $charge->lease()->sole()->landlord()->sole();
            app(RecordManualPayment::class)->record($charge, app(AmountDue::class)->on($charge->refresh())->totalCents(), BusinessClock::today(), 'Dinheiro', $landlord);
            app(FakeGateway::class)->pay($paymentId);
            app(PaymentSync::class)->syncProviderPayment($paymentId);
        },
        'refund' => function (Charge $charge) use ($random): void {
            $payment = $charge->payments()->reorder('refunded_cents')->first();
            if (! is_null($payment)) {
                app(RefundPayment::class)->refund($payment, $random->getInt(1, $payment->amount_cents), 'Estorno', $charge->lease()->sole()->landlord()->sole());
            }
        },
        'cancel' => fn (Charge $charge) => app(CancelCharge::class)->cancel($charge, 'Engano', $charge->lease()->sole()->landlord()->sole()),
        'break' => function () use ($gateway, $random): void {
            $gateway->{['cancelFailures', 'timeoutsAfterRefund', 'timeoutsBeforeRefund', 'refundRefusals'][$random->getInt(0, 3)]} = 1;
        },
        'nextDays' => function () use ($random): void {
            BusinessClock::fix(BusinessClock::now()->setTimezone(BusinessClock::TIMEZONE)->addDays($random->getInt(1, 9))->toDateTimeString());
            app(GenerateCharges::class)->forAll();
        },
    ];
    $deck = ['open', 'open', 'open', 'partial', 'partial', 'pay', 'pay', 'pay', 'pay', 'manual', 'manual', 'crossed', 'refund', 'refund', 'cancel', 'break', 'nextDays'];

    $done = 0;
    foreach (range(1, 600) as $step) {
        $charges = Charge::query()->orderBy('id')->get();
        try {
            $actions[$deck[$random->getInt(0, count($deck) - 1)]]($charges[$random->getInt(0, $charges->count() - 1)]);
            $done++;
        } catch (PaymentException) {
            // Pedido que não cabia, como estornar mais do que resta. A recusa é o certo.
        }
        $this->travel(5)->seconds();
    }
    $this->travel(61)->seconds();
    app(ReconcilePayments::class)->run();
    app(ReconcilePayments::class)->run();

    expect($done)->toBeGreaterThan(120)
        ->and(Payment::query()->count())->toBeGreaterThan(20)
        ->and(Refund::query()->where('status', RefundStatus::Done)->count())->toBeGreaterThan(5)
        ->and(Payment::query()->where('excess_cents', '>', 0)->count())->toBeGreaterThan(0);

    foreach (Charge::query()->with('payments.refunds')->get() as $charge) {
        $settled = new PaymentAllocation;
        $received = 0;
        $returned = 0;
        foreach ($charge->payments as $payment) {
            $received += $payment->amount_cents;
            $settled = new PaymentAllocation(...array_map(
                fn (int $first, int $second): int => $first + $second, array_values((array) $settled), array_values((array) $payment->allocation()),
            ));
            $doneCents = 0;
            foreach ($payment->refunds->where('status', RefundStatus::Done) as $refund) {
                $doneCents += $refund->amount_cents;
                $settled = $settled->minus($refund->allocation());
            }
            $returned += $doneCents;
            expect($payment->refunded_cents)->toBe($doneCents)->toBeLessThanOrEqual($payment->amount_cents);
        }

        $dueCents = app(AmountDue::class)->on($charge)->totalCents();
        expect($received - $returned)->toBe($settled->totalCents())
            ->and($charge->settled_cents)->toBe($settled->principalCents)->toBeLessThanOrEqual($charge->total_cents)
            ->and(min((array) $settled))->toBeGreaterThanOrEqual(0)
            ->and($charge->status === ChargeStatus::Paid ? $dueCents : 0)->toBe(0)
            ->and($charge->status === ChargeStatus::Open ? $dueCents : 1)->toBeGreaterThan(0)
            ->and(PaymentRequest::query()->where('charge_id', $charge->id)->whereNotNull('open_charge_id')->count())->toBeLessThanOrEqual(1);
    }

    // Um recibo por baixa, numerado por locador sem buraco nem repetição.
    foreach ($landlords as $landlord) {
        $numbers = Receipt::query()->where('landlord_id', $landlord->id)->orderBy('number')->pluck('number')->all();
        expect($numbers)->toBe(range(1, count($numbers)));
    }
    expect(Receipt::query()->count())->toBe(Payment::query()->count());

    // No provedor, só está de pé o que aqui também está.
    $alive = FakeCharge::query()->where('status', 'active')->orderBy('id')->pluck('id')->all();
    $open = PaymentRequest::query()->whereNotNull('open_charge_id')->orderBy('provider_payment_id')->pluck('provider_payment_id')->all();
    expect($alive)->toBe($open)->and(PaymentRequest::query()->whereNotNull('cancel_pending_since')->count())->toBe(0);
})->with([20_261_225, 7, 42]);
