<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Models\Inspection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class InspectionPolicy
{
    public function view(User $user, Inspection $inspection): Response
    {
        $lease = $inspection->lease()->firstOrFail();

        return $lease->tenant_id === $user->id || $user->actsFor($lease->landlord_id, ManagerPermission::Leases)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewAsLandlord(User $user, Inspection $inspection): Response
    {
        return $user->actsFor($inspection->lease()->firstOrFail()->landlord_id, ManagerPermission::Leases) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsTenant(User $user, Inspection $inspection): Response
    {
        return $inspection->lease()->firstOrFail()->tenant_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
