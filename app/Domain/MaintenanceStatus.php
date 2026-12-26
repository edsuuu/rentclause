<?php

declare(strict_types=1);

namespace App\Domain;

enum MaintenanceStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberto',
            self::InProgress => 'Em andamento',
            self::Resolved => 'Resolvido',
        };
    }

    public function inSentence(): string
    {
        return match ($this) {
            self::Open => 'aberto',
            self::InProgress => 'em andamento',
            self::Resolved => 'resolvido',
        };
    }
}
