<?php

declare(strict_types=1);

namespace App\Domain;

enum LeaseVersionKind: string
{
    case Contract = 'contract';
    case Addendum = 'addendum';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Contrato',
            self::Addendum => 'Aditivo',
        };
    }
}
