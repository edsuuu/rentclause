<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Gateways\PaymentGateway;
use App\Gateways\ProviderPayment;
use App\Gateways\WebhookNotice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Log;

/**
 * Leva para cá o que o provedor diz agora. O aviso só aponta qual pagamento reler: valor, estado e data
 * vêm sempre da releitura, e por isso a ordem dos avisos não importa.
 */
final class PaymentSync
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SettleCharge $settleCharge,
        private readonly RefundPayment $refundPayment,
        private readonly CancelPaymentRequest $cancelPaymentRequest,
    ) {}

    /**
     * O evento só ganha processed_at depois de a baixa estar gravada. Se algo falha antes, a exceção
     * sobe, a resposta é 5xx e o reenvio do provedor conclui.
     *
     * @throws GatewayException
     */
    public function receive(WebhookNotice $notice): void
    {
        PaymentEvent::query()->insertOrIgnore([
            'event_key' => $notice->eventKey,
            'provider' => $this->gateway->name(),
            'provider_payment_id' => $notice->providerPaymentId,
            'created_at' => now(),
        ]);
        $event = PaymentEvent::query()->where('event_key', $notice->eventKey)->firstOrFail();
        if (! is_null($event->processed_at)) {
            return;
        }

        $this->syncProviderPayment($notice->providerPaymentId, $notice->landlordId);
        $event->update(['processed_at' => now()]);
    }

    /**
     * @param  int|null  $landlordId  o dono da conta lida; a emissão precisa ser de uma cobrança dele
     *
     * @throws GatewayException
     */
    public function syncProviderPayment(string $providerPaymentId, ?int $landlordId = null): void
    {
        $providerPayment = $this->gateway->find($providerPaymentId, $landlordId);
        if (is_null($providerPayment)) {
            throw new GatewayException("Pagamento {$providerPaymentId} não encontrado no provedor.");
        }

        $paymentRequest = PaymentRequest::query()->where('external_reference', $providerPayment->externalReference)->first();
        if (is_null($paymentRequest) || (! is_null($landlordId) && $paymentRequest->charge()->firstOrFail()->landlordId() !== $landlordId)) {
            Log::channel('payments')->warning('[WARN] aviso de pagamento que não saiu daqui', ['provider_payment_id' => $providerPaymentId]);

            return;
        }

        $this->apply($paymentRequest, $providerPayment);
    }

    /**
     * Liga a emissão reservada ao pagamento criado no provedor e aplica o estado dele, que já pode ser
     * pago. Se a emissão foi cancelada enquanto o provedor criava, o pagamento recém-criado cai também.
     */
    public function activate(PaymentRequest $paymentRequest, ProviderPayment $providerPayment): PaymentRequest
    {
        $affectedRows = PaymentRequest::query()
            ->whereKey($paymentRequest->id)
            ->where('status', PaymentRequestStatus::Reserved)
            ->update([
                'status' => PaymentRequestStatus::Active,
                'provider_payment_id' => $providerPayment->id,
                'pix_code' => $providerPayment->pixCode,
                'digitable_line' => $providerPayment->digitableLine,
            ]);

        if ($affectedRows === 0) {
            PaymentRequest::query()
                ->whereKey($paymentRequest->id)
                ->whereNull('open_charge_id')
                ->where('status', '!=', PaymentRequestStatus::Paid)
                ->update(['provider_payment_id' => $providerPayment->id, 'cancel_pending_since' => now()]);
        }

        $this->apply($paymentRequest, $providerPayment);
        $this->cancelPaymentRequest->atProvider($paymentRequest->id);

        return $paymentRequest->refresh();
    }

    private function apply(PaymentRequest $paymentRequest, ProviderPayment $providerPayment): void
    {
        if ($providerPayment->status === PaymentRequestStatus::Paid) {
            $this->settleCharge->fromProvider(
                $paymentRequest,
                $providerPayment->id,
                $providerPayment->amountCents,
                $providerPayment->paidAt ?? BusinessClock::now(),
            );
            $payment = Payment::query()
                ->where('provider', $paymentRequest->provider)
                ->where('provider_payment_id', $providerPayment->id)
                ->firstOrFail();
            $this->refundPayment->syncFromProvider($payment, $providerPayment->refunds);

            return;
        }

        if ($providerPayment->status === PaymentRequestStatus::Canceled) {
            PaymentRequest::query()
                ->whereKey($paymentRequest->id)
                ->where('status', '!=', PaymentRequestStatus::Paid)
                ->update(['status' => PaymentRequestStatus::Canceled, 'open_charge_id' => null, 'cancel_pending_since' => null]);

            return;
        }

        // Vencida aqui não quer dizer morta lá: o Pix do Asaas aceita pagamento por meses.
        if ($providerPayment->status === PaymentRequestStatus::Expired && ! is_null($paymentRequest->refresh()->open_charge_id)) {
            $this->cancelPaymentRequest->forCharge($paymentRequest->charge_id, PaymentRequestStatus::Expired);
        }
    }
}
