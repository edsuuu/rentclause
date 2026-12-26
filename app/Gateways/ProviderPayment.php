<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\PaymentRequestStatus;
use Carbon\CarbonImmutable;

/**
 * O pagamento como o provedor o vê agora.
 */
final readonly class ProviderPayment
{
    /**
     * @param  int  $amountCents  o valor emitido ou, depois de pago, o valor que entrou, sem descontar estorno
     * @param  string|null  $pixCode  só vem ao criar e ao procurar pela referência; o boleto também
     * @param  CarbonImmutable|null  $paidAt  em UTC
     * @param  array<int, ProviderRefund>  $refunds
     */
    public function __construct(
        public string $id,
        public string $externalReference,
        public PaymentRequestStatus $status,
        public int $amountCents,
        public ?string $pixCode = null,
        public ?CarbonImmutable $paidAt = null,
        public ?string $digitableLine = null,
        public array $refunds = [],
    ) {}
}
