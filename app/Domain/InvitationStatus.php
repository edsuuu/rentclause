<?php

declare(strict_types=1);

namespace App\Domain;

enum InvitationStatus: string
{
    case Pending = 'pending';
    case NotSent = 'not_sent';
    case Expired = 'expired';
    case Accepted = 'accepted';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Convite enviado',
            self::NotSent => 'E-mail não saiu',
            self::Expired => 'Convite vencido',
            self::Accepted => 'Convite aceito',
            self::Canceled => 'Convite cancelado',
        };
    }
}
