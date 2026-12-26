<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Models\MaintenanceRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class MaintenanceRequestPolicy
{
    public function view(User $user, MaintenanceRequest $maintenanceRequest): Response
    {
        $lease = $maintenanceRequest->lease()->firstOrFail();

        return $lease->tenant_id === $user->id || $user->actsFor($lease->landlord_id, ManagerPermission::Maintenance)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewAsLandlord(User $user, MaintenanceRequest $maintenanceRequest): Response
    {
        return $user->actsFor($maintenanceRequest->lease()->firstOrFail()->landlord_id, ManagerPermission::Maintenance) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsTenant(User $user, MaintenanceRequest $maintenanceRequest): Response
    {
        return $maintenanceRequest->lease()->firstOrFail()->tenant_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
