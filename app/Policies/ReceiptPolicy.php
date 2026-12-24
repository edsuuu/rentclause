<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ReceiptPolicy
{
    public function view(User $user, Receipt $receipt): Response
    {
        $isVisible = Receipt::query()->whereKey($receipt->id)->visibleTo($user)->exists();

        return $isVisible ? Response::allow() : Response::denyAsNotFound();
    }
}
