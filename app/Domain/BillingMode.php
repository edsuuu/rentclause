<?php

declare(strict_types=1);

namespace App\Domain;

enum BillingMode: string
{
    case Postpaid = 'postpaid';
    case Prepaid = 'prepaid';

    public function label(): string
    {
        return match ($this) {
            self::Postpaid => 'No mês seguinte ao de uso',
            self::Prepaid => 'No próprio mês de uso (só sem garantia)',
        };
    }
}
