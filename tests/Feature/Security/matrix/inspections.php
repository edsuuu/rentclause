<?php

declare(strict_types=1);

use Tests\Support\AccessWorld;

/*
 * A vistoria e as fotos dela. A foto de um cômodo não abre pelo endereço de outra vistoria.
 */

$inspection = fn (AccessWorld $world): array => ['inspection' => $world->inspectionPhoto()->room()->firstOrFail()->inspection_id];
$photo = fn (AccessWorld $world): array => [...$inspection($world), 'photo' => $world->inspectionPhoto()->id];

return [
    'rows' => [
        'landlord.inspections.show' => ['parameters' => $inspection, 'allow' => ['landlord' => 200, 'manager-leases' => 200]],
        'tenant.inspections.show' => ['parameters' => $inspection, 'allow' => ['tenant' => 200]],
        'inspections.photo' => ['parameters' => $photo, 'allow' => ['landlord' => 200, 'tenant' => 200, 'manager-leases' => 200]],
        'inspections.photo|inexistente' => ['parameters' => fn (AccessWorld $world): array => [...$inspection($world), 'photo' => 999_999], 'allow' => []],
    ],
];
