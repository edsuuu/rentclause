<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class DocumentPolicy
{
    public function view(User $user, Document $document): Response
    {
        $lease = $document->lease()->firstOrFail();
        $isForGuarantor = in_array($document->kind, ['contract', 'addendum'], true);

        $canView = $lease->isVisibleTo($user)
            || ($isForGuarantor && $lease->isReadableBy($user))
            || $user->actsFor($lease->landlord_id, ManagerPermission::Leases);

        return $canView ? Response::allow() : Response::denyAsNotFound();
    }
}
