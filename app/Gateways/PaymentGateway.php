<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Exceptions\GatewayException;
use App\Exceptions\InvalidWebhookException;
use App\Models\PaymentRequest;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    /**
     * Cria o pagamento com a referência da emissão. Não é idempotente: depois de uma falha, quem chama
     * procura pela referência antes de repetir.
     *
     * @throws GatewayException
     */
    public function create(PaymentRequest $paymentRequest): ProviderPayment;

    /**
     * @throws GatewayException
     */
    public function find(string $providerPaymentId): ?ProviderPayment;

    /**
     * @throws GatewayException
     */
    public function findByReference(string $externalReference): ?ProviderPayment;

    /**
     * @throws InvalidWebhookException
     */
    public function readWebhook(Request $request): WebhookNotice;
}
