<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\LeaseStatus;
use App\Domain\ManagerPermission;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * O que não é da pessoa responde 404, para não confirmar que existe. No lado do locador entra também o
 * administrador com permissão de contratos.
 */
final class LeasePolicy
{
    public function view(User $user, Lease $lease): Response
    {
        return $lease->isVisibleTo($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsLandlord(User $user, Lease $lease): Response
    {
        return $user->actsFor($lease->landlord_id, ManagerPermission::Leases) ? Response::allow() : Response::denyAsNotFound();
    }

    public function viewAsTenant(User $user, Lease $lease): Response
    {
        return $lease->tenant_id === $user->id && $lease->status !== LeaseStatus::Draft
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * O fiador e o cônjuge entram ainda no rascunho, para declarar o estado civil; o texto só abre depois do envio.
     */
    public function viewAsGuarantor(User $user, Lease $lease): Response
    {
        return $lease->isGuaranteedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * O texto do contrato, em qualquer das três áreas.
     */
    public function read(User $user, Lease $lease): Response
    {
        return $lease->isReadableBy($user) || $user->actsFor($lease->landlord_id, ManagerPermission::Leases) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Aditivo, reajuste e encerramento: só do lado do locador e só com o contrato ativo.
     */
    public function manageActive(User $user, Lease $lease): Response
    {
        return $user->actsFor($lease->landlord_id, ManagerPermission::Leases) && $lease->status === LeaseStatus::Active
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function settle(User $user, Lease $lease): Response
    {
        return $user->actsFor($lease->landlord_id, ManagerPermission::Leases) && $lease->status === LeaseStatus::Ended
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function answerSettlement(User $user, Lease $lease): Response
    {
        return $lease->tenant_id === $user->id && $lease->status === LeaseStatus::Ended
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Lease $lease): Response
    {
        return $user->actsFor($lease->landlord_id, ManagerPermission::Leases) && $lease->status === LeaseStatus::Draft
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
