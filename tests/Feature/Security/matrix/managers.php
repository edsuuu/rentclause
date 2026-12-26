<?php

declare(strict_types=1);

use App\Domain\ManagerPermission;
use App\Models\User;
use Tests\Support\AccessWorld;

/*
 * O administrador do locador, um para cada permissão e um que já perdeu as três. Fora da permissão é 404, também nas
 * rotas de contrato e de recibo que nasceram antes dele. Imóvel é só do dono, e a API
 * só lista o que é das partes: o PDF do recibo segue a mesma política da web.
 */

$leases = ['manager-leases' => 200];
$finances = ['manager-finances' => 200];

return [
    'personas' => [
        'manager-finances' => fn (AccessWorld $world): User => $world->manager(ManagerPermission::Finances),
        'manager-maintenance' => fn (AccessWorld $world): User => $world->manager(ManagerPermission::Maintenance),
        'manager-leases' => fn (AccessWorld $world): User => $world->manager(ManagerPermission::Leases),
        'manager-revoked' => fn (AccessWorld $world): User => $world->manager(null),
    ],
    'allow' => [
        'landlord.leases.show' => $leases,
        'landlord.leases.show|rascunho' => $leases,
        'landlord.leases.show|com fiador' => $leases,
        'landlord.leases.edit|rascunho' => $leases,
        'landlord.leases.invitation' => $leases,
        'landlord.leases.version' => $leases,
        'landlord.leases.version|rascunho' => $leases,
        'landlord.leases.addendum' => $leases,
        'landlord.leases.adjust' => $leases,
        'landlord.leases.end' => $leases,
        'landlord.leases.settlement' => $leases,
        'documents.show' => $leases,
        'documents.show|contrato com fiador' => $leases,
        'receipts.pdf' => $finances,
        'receipts.pdf|com fiador' => $finances,
        'api.receipts.pdf' => $finances,
    ],
];
