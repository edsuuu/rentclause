<?php

declare(strict_types=1);

namespace App\Domain;

enum LeaseVersionStatus: string
{
    case Draft = 'draft';
    case AwaitingSignature = 'awaiting_signature';
    case Signed = 'signed';
    case Canceled = 'canceled';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::AwaitingSignature => 'Aguardando assinatura',
            self::Signed => 'Assinada',
            self::Canceled => 'Cancelada',
            self::Declined => 'Recusada',
        };
    }
}
