<?php

declare(strict_types=1);

namespace App\Gateways;

final readonly class WebhookNotice
{
    public function __construct(
        public string $eventKey,
        public string $providerPaymentId,
    ) {}
}
