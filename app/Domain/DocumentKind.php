<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Tudo que sai do disco privado, e que por isso deixa rastro em document_accesses.
 */
enum DocumentKind: string
{
    case Document = 'document';
    case Receipt = 'receipt';
    case PropertyPhoto = 'property_photo';
    case InspectionPhoto = 'inspection_photo';
    case MaintenancePhoto = 'maintenance_photo';
    case PersonalData = 'personal_data';
}
