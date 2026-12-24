<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Http\Resources\DeviceResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class DeviceController
{
    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        return DeviceResource::collection($user->tokens()->orderByDesc('id')->get());
    }

    public function destroy(#[CurrentUser] User $user, int $device): Response
    {
        $user->tokens()->findOrFail($device)->delete();

        return response()->noContent();
    }
}
