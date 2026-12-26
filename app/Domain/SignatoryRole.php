<?php

declare(strict_types=1);

namespace App\Domain;

enum SignatoryRole: string
{
    case Landlord = 'landlord';
    case Tenant = 'tenant';
    case Guarantor = 'guarantor';
    case GuarantorSpouse = 'guarantor_spouse';

    public function label(): string
    {
        return match ($this) {
            self::Landlord => 'Locador',
            self::Tenant => 'Locatário',
            self::Guarantor => 'Fiador',
            self::GuarantorSpouse => 'Cônjuge do fiador',
        };
    }
}
