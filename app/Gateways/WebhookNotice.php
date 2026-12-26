<?php

declare(strict_types=1);

namespace App\Gateways;

final readonly class WebhookNotice
{
    /**
     * @param  int|null  $landlordId  de quem é a conta que avisou, quando o provedor tem uma por locador
     */
    public function __construct(
        public string $eventKey,
        public string $providerPaymentId,
        public ?int $landlordId = null,
    ) {}
}
