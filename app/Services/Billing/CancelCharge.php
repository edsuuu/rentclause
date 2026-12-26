<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\AuditAction;
use App\Domain\ChargeStatus;
use App\Exceptions\PaymentException;
use App\Models\Charge;
use App\Models\User;
use App\Services\Access\AuditLog;
use App\Support\BusinessClock;
use App\Support\Reason;
use Illuminate\Support\Facades\DB;

final class CancelCharge
{
    public function __construct(
        private readonly CancelPaymentRequest $cancelPaymentRequest,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * Cancela a cobrança e a emissão dela. O que já foi pago precisa ser estornado antes, para o dinheiro
     * não ficar sem dono.
     *
     * @throws PaymentException
     */
    public function cancel(Charge $charge, string $reason, User $author): Charge
    {
        $reason = Reason::from($reason);

        return DB::transaction(function () use ($charge, $reason, $author): Charge {
            $charge = Charge::claim($charge->id);
            if ($charge->status !== ChargeStatus::Open) {
                throw new PaymentException('Esta cobrança não está em aberto.');
            }

            if ($charge->settled_cents > 0 || $charge->payments()->whereColumn('refunded_cents', '<', 'amount_cents')->exists()) {
                throw new PaymentException('Esta cobrança já recebeu pagamento. Estorne antes de cancelar.');
            }

            $charge->update([
                'status' => ChargeStatus::Canceled,
                'canceled_at' => BusinessClock::now(),
                'cancel_reason' => $reason,
                'canceled_by_id' => $author->id,
            ]);
            $this->cancelPaymentRequest->forCharge($charge->id);
            $this->auditLog->add($author, AuditAction::ChargeCanceled, $charge->id, $charge->landlordId());

            return $charge;
        }, 3);
    }
}
