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
        $isOnlyTenant = ! is_null($user) && ! $user->isLandlord() && ($user->isTenant() || $user->isInvited());

        return redirect()->route($isOnlyTenant ? 'tenant.dashboard' : 'landlord.dashboard');
    }
}
