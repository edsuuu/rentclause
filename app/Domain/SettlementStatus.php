<?php

declare(strict_types=1);

namespace App\Domain;

enum SettlementStatus: string
{
    case Open = 'open';
    case Unanswered = 'unanswered';
    case Accepted = 'accepted';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Em preparo pelo locador',
            self::Unanswered => 'Não aceito: o locatário ainda não respondeu',
            self::Accepted => 'Aceito pelo locatário',
            self::Disputed => 'Não aceito: contestado pelo locatário',
        };
    }
}
