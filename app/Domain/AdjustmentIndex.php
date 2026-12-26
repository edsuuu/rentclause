<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Só índice de preços: a lei proíbe prender o aluguel ao câmbio e ao salário mínimo (Lei 8.245/1991, art. 17).
 */
enum AdjustmentIndex: string
{
    case None = 'none';
    case Ipca = 'ipca';
    case Inpc = 'inpc';
    case IgpM = 'igp-m';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sem reajuste por índice',
            self::Ipca => 'IPCA',
            self::Inpc => 'INPC',
            self::IgpM => 'IGP-M',
        };
    }
}
