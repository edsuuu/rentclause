<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\AuditAction;
use App\Domain\ChargeStatus;
use App\Domain\PaymentAllocation;
use App\Domain\RefundMethod;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\PaymentException;
use App\Gateways\PaymentGateway;
use App\Gateways\ProviderRefund;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Support\BusinessClock;
use App\Support\Reason;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Estorno total ou parcial. O valor é reservado antes de chamar o provedor, para a soma nunca passar do
 * que foi pago, e a cobrança só reabre quando o dinheiro voltou. A de mês posterior às chaves nunca reabre.
 */
final class RefundPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AmountDue $amountDue,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * Volta pendente quando o provedor ainda não concluiu ou não respondeu; a conciliação termina.
     *
     * @param  RefundMethod  $method  Manual registra dinheiro devolvido por fora; é o único da baixa manual
     *
     * @throws PaymentException
     */
    public function refund(Payment $payment, int $amountCents, string $reason, User $author, RefundMethod $method = RefundMethod::Provider): Refund
    {
        $reason = Reason::from($reason);
        if ($amountCents < 1) {
            throw new PaymentException('Informe um valor maior que zero.');
        }

        $reference = 'rentclause-refund-'.Str::uuid();
        if ($method === RefundMethod::Manual || $payment->provider === Payment::MANUAL) {
            return DB::transaction(function () use ($payment, $amountCents, $reference, $reason, $author): Refund {
                $refund = $this->reserve($payment, $amountCents, $reference, RefundMethod::Manual, $reason, $author->id);
                $this->finish($payment, $refund, BusinessClock::now());

                return $refund->refresh();
            }, 3);
        }

        $refund = $this->reserve($payment, $amountCents, $reference, RefundMethod::Provider, $reason, $author->id);
        try {
            $status = $this->gateway->refund($refund);
        } catch (GatewayException $exception) {
            Log::channel('payments')->error('[ERRO] falha ao pedir o estorno ao provedor', ['exception' => $exception, 'refund_id' => $refund->id]);
            if (! $exception->wasRefused) {
                return $refund;
            }

            $this->fail($payment, $refund);

            throw new PaymentException('O provedor recusou o estorno. Se devolver o dinheiro por fora, registre a devolução.', previous: $exception);
        }

        $this->advance($payment, $refund, $status, BusinessClock::now());

        return $refund->refresh();
    }

    /**
     * Traz para cá os estornos que o provedor mostra, inclusive os feitos direto no painel dele. O pendente
     * que ele não conhece, passado o prazo da chamada, nunca aconteceu.
     *
     * @param  array<int, ProviderRefund>  $providerRefunds
     */
    public function syncFromProvider(Payment $payment, array $providerRefunds): void
    {
        foreach ($providerRefunds as $providerRefund) {
            $refund = Refund::query()->where('reference', $providerRefund->reference)->first() ?? $this->adopt($payment, $providerRefund);
            if ($refund?->status === RefundStatus::Failed && $providerRefund->status === RefundStatus::Done) {
                Log::channel('payments')->error('[ERRO] o provedor devolveu um estorno que aqui consta como recusado', ['refund_id' => $refund->id]);
            }
            if (! is_null($refund)) {
                $this->advance($payment, $refund, $providerRefund->status, $providerRefund->refundedAt ?? BusinessClock::now());
            }
        }

        $lostRefunds = $payment->refunds()
            ->where('method', RefundMethod::Provider)
            ->where('status', RefundStatus::Pending)
            ->whereNotIn('reference', array_map(fn (ProviderRefund $providerRefund): string => $providerRefund->reference, $providerRefunds))
            ->where('created_at', '<=', now()->subSeconds((int) config('rentclause.payment.reservation_seconds')))
            ->get();
        foreach ($lostRefunds as $refund) {
            $this->fail($payment, $refund);
        }
    }

    private function adopt(Payment $payment, ProviderRefund $providerRefund): ?Refund
    {
        if ($providerRefund->status !== RefundStatus::Done) {
            return null;
        }

        try {
            return $this->reserve($payment, $providerRefund->amountCents, $providerRefund->reference, RefundMethod::Provider, 'Estorno feito direto no provedor.', null);
        } catch (PaymentException $exception) {
            Log::channel('payments')->error('[ERRO] estorno do provedor não cabe no pagamento', ['exception' => $exception, 'payment_id' => $payment->id]);

            return null;
        }
    }

    private function advance(Payment $payment, Refund $refund, RefundStatus $status, CarbonImmutable $refundedAt): void
    {
        match ($status) {
            RefundStatus::Done => $this->finish($payment, $refund, $refundedAt),
            RefundStatus::Failed => $this->fail($payment, $refund),
            RefundStatus::Pending => null,
        };
    }

    /**
     * @throws PaymentException
     */
    private function reserve(Payment $payment, int $amountCents, string $reference, RefundMethod $method, string $reason, ?int $authorId): Refund
    {
        return DB::transaction(function () use ($payment, $amountCents, $reference, $method, $reason, $authorId): Refund {
            Charge::claim($payment->charge_id);
            $existing = Refund::query()->where('reference', $reference)->first();
            if (! is_null($existing)) {
                return $existing;
            }

            $affectedRows = Payment::query()
                ->whereKey($payment->id)
                ->whereRaw('refunded_cents + ? <= amount_cents', [$amountCents])
                ->increment('refunded_cents', $amountCents);
            if ($affectedRows === 0) {
                throw new PaymentException('O estorno passa do que ainda pode ser devolvido deste pagamento.');
            }

            $left = $payment->allocation();
            foreach ($payment->refunds()->where('status', '!=', RefundStatus::Failed)->get() as $previous) {
                $left = $left->minus($previous->allocation());
            }
            $allocation = PaymentAllocation::giveBack($amountCents, $left);

            $refund = Refund::query()->create([
                'payment_id' => $payment->id,
                'reference' => $reference,
                'method' => $method,
                'status' => RefundStatus::Pending,
                'amount_cents' => $amountCents,
                'fine_cents' => $allocation->fineCents,
                'interest_cents' => $allocation->interestCents,
                'excess_cents' => $allocation->excessCents,
                'reason' => $reason,
                'author_id' => $authorId,
            ])->refresh();
            if (! is_null($authorId)) {
                $this->auditLog->add(User::query()->findOrFail($authorId), AuditAction::PaymentRefunded, $refund->id, $payment->charge()->firstOrFail()->landlordId());
            }

            return $refund;
        }, 3);
    }

    private function finish(Payment $payment, Refund $refund, CarbonImmutable $refundedAt): void
    {
        DB::transaction(function () use ($payment, $refund, $refundedAt): void {
            Charge::claim($payment->charge_id);
            $affectedRows = Refund::query()
                ->whereKey($refund->id)
                ->where('status', RefundStatus::Pending)
                ->update(['status' => RefundStatus::Done, 'refunded_at' => $refundedAt]);
            if ($affectedRows === 0) {
                return;
            }

            Charge::query()->whereKey($payment->charge_id)->decrement('settled_cents', $refund->allocation()->principalCents);
            if ($refund->excess_cents === $refund->amount_cents) {
                return;
            }

            $charge = Charge::query()->findOrFail($payment->charge_id);
            if ($charge->isAfterKeys()) {
                $this->cancelWhenEmpty($charge, $refund);
            } elseif ($charge->status === ChargeStatus::Paid && $this->amountDue->on($charge)->totalCents() > 0) {
                $charge->update(['status' => ChargeStatus::Open]);
            }

            // A emissão aberta ficou com o valor de antes do estorno.
            $this->cancelPaymentRequest->forCharge($charge->id);
        }, 3);
    }

    /**
     * Enquanto sobra dinheiro, a cobrança fica como está e o resto volta no acerto.
     */
    private function cancelWhenEmpty(Charge $charge, Refund $refund): void
    {
        if ($charge->status === ChargeStatus::Canceled || $charge->holdsMoney()) {
            return;
        }

        $charge->update([
            'status' => ChargeStatus::Canceled,
            'canceled_at' => BusinessClock::now(),
            'cancel_reason' => "Chaves entregues em {$charge->lease()->firstOrFail()->keys_returned_on?->format('d/m/Y')} e pagamento devolvido",
            'canceled_by_id' => $refund->author_id,
        ]);
    }

    private function fail(Payment $payment, Refund $refund): void
    {
        DB::transaction(function () use ($payment, $refund): void {
            Charge::claim($payment->charge_id);
            $affectedRows = Refund::query()
                ->whereKey($refund->id)
                ->where('status', RefundStatus::Pending)
                ->update(['status' => RefundStatus::Failed]);
            if ($affectedRows === 1) {
                Payment::query()->whereKey($payment->id)->decrement('refunded_cents', $refund->amount_cents);
            }
        }, 3);
    }
}
