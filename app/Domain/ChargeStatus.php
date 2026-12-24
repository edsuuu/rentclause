<?php

declare(strict_types=1);

namespace App\Domain;

enum ChargeStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Canceled = 'canceled';
}
