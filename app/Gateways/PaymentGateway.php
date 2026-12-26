<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\RefundStatus;
use App\Exceptions\GatewayException;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentException;
use App\Models\PaymentRequest;
use App\Models\Refund;
use Illuminate\Http\Request;

/**
 * $landlordId diz em qual conta olhar: no provedor real cada locador tem a sua.
 */
interface PaymentGateway
{
    public function name(): string;

    /**
     * Cria o pagamento com a referência da emissão. Não é idempotente: depois de uma falha, quem chama
     * procura pela referência antes de repetir.
     *
     * @throws GatewayException
     * @throws PaymentException quando falta algo que só a pessoa resolve
     */
    public function create(PaymentRequest $paymentRequest): ProviderPayment;

    /**
     * @throws GatewayException
     */
    public function find(string $providerPaymentId, ?int $landlordId): ?ProviderPayment;

    /**
     * @throws GatewayException
     */
    public function findByReference(string $externalReference, ?int $landlordId): ?ProviderPayment;

    /**
     * Tira o pagamento do ar. Pagamento que já entrou não é cancelado: é recusa.
     *
     * @throws GatewayException
     */
    public function cancel(string $providerPaymentId, ?int $landlordId): void;

    /**
     * Também não é idempotente: a referência do estorno volta na releitura e diz se ele aconteceu.
     *
     * @throws GatewayException
     */
    public function refund(Refund $refund): RefundStatus;

    /**
     * Nulo quando o aviso é legítimo mas não fala de pagamento.
     *
     * @throws InvalidWebhookException
     */
    public function readWebhook(Request $request): ?WebhookNotice;
}
