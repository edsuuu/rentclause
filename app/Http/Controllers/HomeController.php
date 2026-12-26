<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class HomeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return redirect()->route(match (true) {
            is_null($user) || $user->isLandlord() => 'landlord.dashboard',
            $user->isTenant() || $user->isInvited() => 'tenant.dashboard',
            ! empty($user->managerPermissions()) => 'landlord.dashboard',
            $user->isGuarantor() => 'guarantor.leases.index',
            default => 'landlord.dashboard',
        });
    }
}
