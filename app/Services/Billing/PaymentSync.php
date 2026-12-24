<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Domain\ChargeStatus;
use App\Domain\PaymentRequestStatus;
use App\Exceptions\GatewayException;
use App\Gateways\PaymentGateway;
use App\Gateways\ProviderPayment;
use App\Gateways\WebhookNotice;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentRequest;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Leva para cá o que o provedor diz agora. O aviso só aponta qual pagamento reler: valor, estado e data
 * vêm sempre da releitura.
 */
final class PaymentSync
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly IssueReceipt $issueReceipt,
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

        $this->syncProviderPayment($notice->providerPaymentId);
        $event->update(['processed_at' => now()]);
    }

    /**
     * @throws GatewayException
     */
    public function syncProviderPayment(string $providerPaymentId): void
    {
        $providerPayment = $this->gateway->find($providerPaymentId);
        if (is_null($providerPayment)) {
            throw new GatewayException("Pagamento {$providerPaymentId} não encontrado no provedor.");
        }

        $paymentRequest = PaymentRequest::query()->where('external_reference', $providerPayment->externalReference)->first();
        if (is_null($paymentRequest)) {
            Log::channel('payments')->warning('[WARN] aviso de pagamento que não saiu daqui', ['provider_payment_id' => $providerPaymentId]);

            return;
        }

        $this->apply($paymentRequest, $providerPayment);
    }

    /**
     * Liga a emissão reservada ao pagamento criado no provedor e aplica o estado dele, que já pode ser
     * pago.
     */
    public function activate(PaymentRequest $paymentRequest, ProviderPayment $providerPayment): PaymentRequest
    {
        PaymentRequest::query()
            ->whereKey($paymentRequest->id)
            ->where('status', PaymentRequestStatus::Reserved)
            ->update([
                'status' => PaymentRequestStatus::Active,
                'provider_payment_id' => $providerPayment->id,
                'pix_code' => $providerPayment->pixCode,
            ]);
        $this->apply($paymentRequest, $providerPayment);

        return $paymentRequest->refresh();
    }

    private function apply(PaymentRequest $paymentRequest, ProviderPayment $providerPayment): void
    {
        if ($providerPayment->status === PaymentRequestStatus::Paid) {
            $this->recordPayment($paymentRequest, $providerPayment);

            return;
        }

        if (in_array($providerPayment->status, [PaymentRequestStatus::Expired, PaymentRequestStatus::Canceled], true)) {
            PaymentRequest::query()
                ->whereKey($paymentRequest->id)
                ->where('status', PaymentRequestStatus::Active)
                ->update(['status' => $providerPayment->status, 'open_charge_id' => null]);
        }
    }

    /**
     * Repetido, atrasado ou em 40 processos, só a primeira inserção passa da chave única, e só ela dá a
     * baixa e emite o recibo.
     */
    private function recordPayment(PaymentRequest $paymentRequest, ProviderPayment $providerPayment): void
    {
        DB::transaction(function () use ($paymentRequest, $providerPayment): void {
            $insertedRows = Payment::query()->insertOrIgnore([
                'charge_id' => $paymentRequest->charge_id,
                'payment_request_id' => $paymentRequest->id,
                'provider' => $paymentRequest->provider,
                'provider_payment_id' => $providerPayment->id,
                'amount_cents' => $providerPayment->amountCents,
                'paid_at' => $providerPayment->paidAt ?? BusinessClock::now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($insertedRows === 0) {
                return;
            }

            PaymentRequest::query()->whereKey($paymentRequest->id)->update([
                'status' => PaymentRequestStatus::Paid,
                'provider_payment_id' => $providerPayment->id,
                'open_charge_id' => null,
            ]);

            $charge = Charge::query()->findOrFail($paymentRequest->charge_id);
            if ($charge->payments()->sum('amount_cents') >= $charge->total_cents) {
                Charge::query()->whereKey($charge->id)->where('status', ChargeStatus::Open)->update(['status' => ChargeStatus::Paid]);
            }

            $payment = Payment::query()
                ->where('provider', $paymentRequest->provider)
                ->where('provider_payment_id', $providerPayment->id)
                ->firstOrFail();
            $this->issueReceipt->issue($payment, $charge);
        }, 3);
    }
}
