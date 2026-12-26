<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\PaymentRequestStatus;
use App\Domain\RefundMethod;
use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Gateways\PaymentGateway;
use App\Models\PaymentRequest;
use App\Models\Refund;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Termina o que ficou pela metade: aviso que não chegou, emissão vencida ou que o provedor não cancelou,
 * estorno sem resposta.
 *
 * ponytail: uma releitura por emissão aberta a cada passada. Com milhares de contratos, filtrar no provedor
 * por data de pagamento. Estorno feito no painel do provedor só entra pelo aviso, que ele reenvia.
 */
final class ReconcilePayments
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentSync $paymentSync,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
    ) {}

    /**
     * Um provedor que falha numa conta não impede as outras.
     *
     * @return array{checked: int, failed: int}
     */
    public function run(): array
    {
        $result = ['checked' => 0, 'failed' => 0];

        $paymentRequests = PaymentRequest::query()
            ->where('provider', $this->gateway->name())
            ->where(fn (Builder $query) => $query->whereNotNull('open_charge_id')->orWhereNotNull('cancel_pending_since'));
        foreach ($paymentRequests->lazyById(200) as $paymentRequest) {
            $this->attempt($result, ['payment_request_id' => $paymentRequest->id], fn () => $this->checkRequest($paymentRequest));
        }

        $refunds = Refund::query()
            ->where('status', RefundStatus::Pending)
            ->where('method', RefundMethod::Provider)
            ->whereRelation('payment', 'provider', $this->gateway->name());
        foreach ($refunds->lazyById(200) as $refund) {
            $this->attempt($result, ['refund_id' => $refund->id], fn () => $this->checkRefund($refund));
        }

        return $result;
    }

    /**
     * @param  array{checked: int, failed: int}  $result
     * @param  array<string, int>  $context
     */
    private function attempt(array &$result, array $context, Closure $check): void
    {
        try {
            $check();
            $result['checked']++;
        } catch (Throwable $exception) {
            $result['failed']++;
            Log::channel('payments')->error('[ERRO] falha ao conciliar com o provedor', ['exception' => $exception, ...$context]);
        }
    }

    /**
     * @throws GatewayException
     */
    private function checkRequest(PaymentRequest $paymentRequest): void
    {
        $landlordId = $paymentRequest->charge()->firstOrFail()->landlordId();
        if (! is_null($paymentRequest->provider_payment_id)) {
            $this->paymentSync->syncProviderPayment($paymentRequest->provider_payment_id, $landlordId);
        } elseif ($paymentRequest->isReservationOver()) {
            $providerPayment = $this->gateway->findByReference($paymentRequest->external_reference, $landlordId);
            if (! is_null($providerPayment)) {
                $this->paymentSync->activate($paymentRequest, $providerPayment);
            }
        }

        $paymentRequest->refresh();
        if (! is_null($paymentRequest->open_charge_id) && $paymentRequest->isPastExpiry()) {
            $this->cancelPaymentRequest->forCharge($paymentRequest->charge_id, PaymentRequestStatus::Expired);

            return;
        }

        $this->cancelPaymentRequest->atProvider($paymentRequest->id);
    }

    /**
     * @throws GatewayException
     */
    private function checkRefund(Refund $refund): void
    {
        $payment = $refund->payment()->firstOrFail();
        $this->paymentSync->syncProviderPayment((string) $payment->provider_payment_id, $payment->charge()->firstOrFail()->landlordId());
    }
}
