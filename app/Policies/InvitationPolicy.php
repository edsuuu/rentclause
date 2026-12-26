<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Domain\SignatoryRole;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class InvitationPolicy
{
    public function update(User $user, Invitation $invitation): Response
    {
        return $user->actsFor($invitation->landlord_id, ManagerPermission::Leases) && $invitation->role === SignatoryRole::Tenant && is_null($invitation->used_at) && is_null($invitation->canceled_at)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
