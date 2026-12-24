<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Reservada é a emissão gravada aqui antes de o provedor responder.
 */
enum PaymentRequestStatus: string
{
    case Reserved = 'reserved';
    case Active = 'active';
    case Paid = 'paid';
    case Canceled = 'canceled';
    case Expired = 'expired';
}
