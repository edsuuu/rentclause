<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Charge;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ChargePolicy
{
    public function view(User $user, Charge $charge): Response
    {
        return $charge->lease()->firstOrFail()->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function pay(User $user, Charge $charge): Response
    {
        return $charge->lease()->firstOrFail()->tenant_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
