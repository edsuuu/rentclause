<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\ManagerPermission;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ReceiptPolicy
{
    public function view(User $user, Receipt $receipt): Response
    {
        $lease = $receipt->payment()->firstOrFail()->charge()->firstOrFail()->lease()->firstOrFail();
        $isVisible = $lease->isVisibleTo($user) || $user->actsFor($lease->landlord_id, ManagerPermission::Finances);

        return $isVisible ? Response::allow() : Response::denyAsNotFound();
    }
}
