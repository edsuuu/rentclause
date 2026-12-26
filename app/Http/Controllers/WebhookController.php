<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvalidWebhookException;
use App\Gateways\PaymentGateway;
use App\Services\Billing\PaymentSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WebhookController
{
    /**
     * Qualquer falha depois da assinatura conferida responde 503, para o provedor reenviar.
     *
     * @throws InvalidWebhookException
     */
    public function __invoke(Request $request, PaymentGateway $gateway, PaymentSync $paymentSync): JsonResponse
    {
        $notice = $gateway->readWebhook($request);
        if (is_null($notice)) {
            return response()->json(['message' => 'ok']);
        }

        try {
            $paymentSync->receive($notice);
        } catch (Throwable $exception) {
            Log::channel('payments')->error('[ERRO] falha ao processar o aviso de pagamento', [
                'exception' => $exception,
                'event_key' => $notice->eventKey,
                'provider_payment_id' => $notice->providerPaymentId,
            ]);

            return response()->json(['message' => 'Aviso não processado. Envie de novo.'], 503);
        }

        return response()->json(['message' => 'ok']);
    }
}
