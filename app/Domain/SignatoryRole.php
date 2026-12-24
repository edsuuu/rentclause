<?php

declare(strict_types=1);

namespace App\Domain;

enum SignatoryRole: string
{
    case Landlord = 'landlord';
    case Tenant = 'tenant';
    case Guarantor = 'guarantor';

    public function label(): string
    {
        return match ($this) {
            self::Landlord => 'Locador',
            self::Tenant => 'Locatário',
            self::Guarantor => 'Fiador',
        };
    }
}
