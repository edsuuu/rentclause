<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Domain\RefundStatus;
use Carbon\CarbonImmutable;

/**
 * Um estorno como o provedor o vê agora.
 */
final readonly class ProviderRefund
{
    /**
     * @param  string  $reference  a que saiu daqui ou, para estorno feito direto no provedor, uma que não muda entre leituras
     * @param  CarbonImmutable|null  $refundedAt  em UTC
     */
    public function __construct(
        public string $reference,
        public RefundStatus $status,
        public int $amountCents,
        public ?CarbonImmutable $refundedAt = null,
    ) {}
}
