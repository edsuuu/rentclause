<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Services\Notices\QueueNotice;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A baixa, venha do provedor ou do locador: reparte o valor, fecha a emissão, numera o recibo e enfileira
 * o aviso, tudo ou nada.
 */
final class SettleCharge
{
    public function __construct(
        private readonly AmountDue $amountDue,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
        private readonly IssueReceipt $issueReceipt,
        private readonly QueueNotice $queueNotice,
    ) {}

    /**
     * Repetido, atrasado ou em 40 processos, o mesmo pagamento do provedor entra uma vez: a trava enfileira
     * e a chave única (provider, provider_payment_id) garante.
     */
    public function fromProvider(PaymentRequest $paymentRequest, string $providerPaymentId, int $amountCents, CarbonImmutable $paidAt): void
    {
        DB::transaction(function () use ($paymentRequest, $providerPaymentId, $amountCents, $paidAt): void {
            $charge = Charge::claim($paymentRequest->charge_id);
            if ($charge->payments()->where('provider', $paymentRequest->provider)->where('provider_payment_id', $providerPaymentId)->exists()) {
                return;
            }

            PaymentRequest::query()->whereKey($paymentRequest->id)->update([
                'status' => PaymentRequestStatus::Paid,
                'provider_payment_id' => $providerPaymentId,
                'open_charge_id' => null,
                'cancel_pending_since' => null,
            ]);

            $this->settle($charge, $this->amountDue->on($charge, BusinessClock::dayOf($paidAt)), [
                'payment_request_id' => $paymentRequest->id,
                'provider' => $paymentRequest->provider,
                'provider_payment_id' => $providerPaymentId,
                'amount_cents' => $amountCents,
                'paid_at' => $paidAt,
            ]);
        }, 3);
    }

    /**
     * @throws PaymentException quando o valor passa do que se deve na data
     */
    public function byHand(Charge $charge, int $amountCents, CarbonImmutable $paidAt, string $reason, int $authorId): Payment
    {
        return DB::transaction(function () use ($charge, $amountCents, $paidAt, $reason, $authorId): Payment {
            $charge = Charge::claim($charge->id);
            if ($charge->status !== ChargeStatus::Open) {
                throw new PaymentException('Esta cobrança não está em aberto.');
            }

            $due = $this->amountDue->on($charge, BusinessClock::dayOf($paidAt));
            if ($amountCents > $due->totalCents()) {
                throw new PaymentException('O valor é maior que o devido nessa data.');
            }

            return $this->settle($charge, $due, [
                'provider' => Payment::MANUAL,
                'amount_cents' => $amountCents,
                'paid_at' => $paidAt,
                'reason' => $reason,
                'recorded_by_id' => $authorId,
            ]);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function settle(Charge $charge, PaymentAllocation $due, array $columns): Payment
    {
        $allocation = PaymentAllocation::abate($columns['amount_cents'], $due);
        $payment = Payment::query()->create([
            ...$columns,
            'charge_id' => $charge->id,
            'fine_cents' => $allocation->fineCents,
            'interest_cents' => $allocation->interestCents,
            'excess_cents' => $allocation->excessCents,
        ])->refresh();

        $isSettled = $charge->status === ChargeStatus::Open && $columns['amount_cents'] >= $due->totalCents();
        $affectedRows = Charge::query()
            ->whereKey($charge->id)
            ->whereRaw('settled_cents + ? <= total_cents', [$allocation->principalCents])
            ->increment('settled_cents', $allocation->principalCents, $isSettled ? ['status' => ChargeStatus::Paid] : []);
        if ($affectedRows === 0) {
            throw new LogicException("A baixa passaria do total da cobrança {$charge->id}.");
        }

        $this->cancelPaymentRequest->forCharge($charge->id);
        $this->issueReceipt->issue($payment, $charge);
        $this->queueNotice->paymentReceived($payment, $charge);

        return $payment;
    }
}
