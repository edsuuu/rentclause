<?php

declare(strict_types=1);

namespace App\Domain;

enum EndReason: string
{
    case TermEnded = 'term_ended';
    case MutualAgreement = 'mutual_agreement';
    case Vacated = 'vacated';
    case Repossession = 'repossession';

    public function label(): string
    {
        return match ($this) {
            self::TermEnded => 'Fim do prazo',
            self::MutualAgreement => 'Comum acordo',
            self::Vacated => 'Desocupação pelo locatário',
            self::Repossession => 'Retomada pelo locador',
        };
    }
}
