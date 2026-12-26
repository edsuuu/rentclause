<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\PaymentRequestStatus;
use App\Gateways\PaymentGateway;
use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * O único lugar que tira uma emissão do ar.
 */
final class CancelPaymentRequest
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * Libera a vaga da cobrança já e cancela no provedor depois do commit. Se o provedor falhar, a marca
     * cancel_pending_since fica e payments:reconcile repete.
     */
    public function forCharge(int $chargeId, PaymentRequestStatus $status = PaymentRequestStatus::Canceled): void
    {
        $paymentRequest = PaymentRequest::query()->where('open_charge_id', $chargeId)->first();
        if (is_null($paymentRequest)) {
            return;
        }

        $affectedRows = PaymentRequest::query()
            ->whereKey($paymentRequest->id)
            ->where('open_charge_id', $chargeId)
            ->update(['status' => $status, 'open_charge_id' => null, 'cancel_pending_since' => now()]);

        if ($affectedRows === 1) {
            DB::afterCommit(fn () => $this->atProvider($paymentRequest->id));
        }
    }

    /**
     * Cancela lá uma emissão que aqui já está marcada. Falha nunca sobe: quem chamou já terminou o que
     * tinha a fazer.
     */
    public function atProvider(int $paymentRequestId): void
    {
        $paymentRequest = PaymentRequest::query()->findOrFail($paymentRequestId);
        if (is_null($paymentRequest->cancel_pending_since)) {
            return;
        }

        try {
            $landlordId = $paymentRequest->charge()->firstOrFail()->landlordId();
            $providerPaymentId = $paymentRequest->provider_payment_id
                ?? $this->gateway->findByReference($paymentRequest->external_reference, $landlordId)?->id;

            // Sem pagamento lá, a criação ainda pode estar a caminho: a marca só sai depois do prazo dela.
            if (is_null($providerPaymentId) && ! $paymentRequest->isReservationOver()) {
                return;
            }

            if (! is_null($providerPaymentId)) {
                $this->gateway->cancel($providerPaymentId, $landlordId);
            }

            PaymentRequest::query()->whereKey($paymentRequestId)->update(['cancel_pending_since' => null, 'provider_payment_id' => $providerPaymentId]);
        } catch (Throwable $exception) {
            Log::channel('payments')->error('[ERRO] a emissão não foi cancelada no provedor', [
                'exception' => $exception,
                'payment_request_id' => $paymentRequestId,
            ]);
        }
    }
}
