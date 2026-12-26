<?php

declare(strict_types=1);

namespace App\Domain;

enum InspectionKind: string
{
    case Entry = 'entry';
    case Exit = 'exit';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Vistoria de entrada',
            self::Exit => 'Vistoria de saída',
        };
    }
}
