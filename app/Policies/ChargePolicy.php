<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Models\Charge;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ChargePolicy
{
    public function view(User $user, Charge $charge): Response
    {
        return $charge->lease()->firstOrFail()->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * A cobrança do lado de quem recebe, com o que já entrou e o que falta.
     */
    public function viewAsLandlord(User $user, Charge $charge): Response
    {
        return $user->actsFor($charge->landlordId(), ManagerPermission::Finances) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Baixa manual, parcial, estorno e cancelamento: só o locador, nunca o administrador.
     */
    public function manage(User $user, Charge $charge): Response
    {
        return $charge->landlordId() === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function pay(User $user, Charge $charge): Response
    {
        return $charge->lease()->firstOrFail()->tenant_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
