<?php

declare(strict_types=1);

namespace App\Domain;

enum MaritalStatus: string
{
    case Single = 'single';
    case Married = 'married';
    case StableUnion = 'stable_union';
    case Divorced = 'divorced';
    case Widowed = 'widowed';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Solteiro ou solteira',
            self::Married => 'Casado ou casada',
            self::StableUnion => 'Em união estável',
            self::Divorced => 'Divorciado ou divorciada',
            self::Widowed => 'Viúvo ou viúva',
        };
    }
}
