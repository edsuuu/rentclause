<?php

declare(strict_types=1);

namespace App\Domain;

enum ChargeItemKind: string
{
    case Rent = 'rent';
    case CondoFee = 'condo_fee';
    case PropertyTax = 'property_tax';
    case Discount = 'discount';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'Aluguel',
            self::CondoFee => 'Condomínio',
            self::PropertyTax => 'IPTU',
            self::Discount => 'Desconto',
        };
    }
}
