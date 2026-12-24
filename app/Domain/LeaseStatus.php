<?php

declare(strict_types=1);

namespace App\Domain;

enum LeaseStatus: string
{
    case Draft = 'draft';
    case AwaitingSignature = 'awaiting_signature';
    case Active = 'active';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::AwaitingSignature => 'Aguardando assinatura',
            self::Active => 'Ativo',
            self::Ended => 'Encerrado',
        };
    }
}
