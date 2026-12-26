<?php

declare(strict_types=1);

use Tests\Support\AccessWorld;

/*
 * O chamado, a conversa e a foto que vai na mensagem.
 */

$request = fn (AccessWorld $world): array => ['maintenanceRequest' => $world->maintenanceMessage()->maintenance_request_id];
$photo = fn (AccessWorld $world): array => [...$request($world), 'message' => $world->maintenanceMessage()->id];

return [
    'rows' => [
        'landlord.maintenance.show' => ['parameters' => $request, 'allow' => ['landlord' => 200, 'manager-maintenance' => 200]],
        'tenant.maintenance.show' => ['parameters' => $request, 'allow' => ['tenant' => 200]],
        'maintenance.photo' => ['parameters' => $photo, 'allow' => ['landlord' => 200, 'tenant' => 200, 'manager-maintenance' => 200]],
        'maintenance.photo|inexistente' => ['parameters' => fn (AccessWorld $world): array => [...$request($world), 'message' => 999_999], 'allow' => []],
    ],
];
