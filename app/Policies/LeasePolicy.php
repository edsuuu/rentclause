<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\LeaseStatus;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * O que não é da pessoa responde 404, para não confirmar que existe.
 */
final class LeasePolicy
{
    public function view(User $user, Lease $lease): Response
    {
        return $lease->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsLandlord(User $user, Lease $lease): Response
    {
        return $lease->landlord_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsTenant(User $user, Lease $lease): Response
    {
        return $lease->tenant_id === $user->id && $lease->status !== LeaseStatus::Draft
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Lease $lease): Response
    {
        return $lease->landlord_id === $user->id && $lease->status === LeaseStatus::Draft
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
