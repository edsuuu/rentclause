<?php

declare(strict_types=1);

namespace App\Domain;

enum GuaranteeType: string
{
    case None = 'none';
    case Deposit = 'deposit';
    case Guarantor = 'guarantor';
    case Insurance = 'insurance';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sem garantia',
            self::Deposit => 'Caução em dinheiro',
            self::Guarantor => 'Fiança',
            self::Insurance => 'Seguro de fiança locatícia',
        };
    }
}
