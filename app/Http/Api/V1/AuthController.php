<?php

declare(strict_types=1);

namespace App\Http\Api\V1;

use App\Http\Requests\StoreTokenRequest;
use App\Http\Resources\DeviceResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class AuthController
{
    /**
     * Um token por aparelho. O valor aparece só nesta resposta; no banco fica o hash. A senha é conferida
     * por validate(), que leva o mesmo tempo com e-mail que existe e que não existe.
     *
     * @throws ValidationException
     */
    public function store(StoreTokenRequest $request): JsonResponse
    {
        $data = $request->validated();
        $email = mb_strtolower(mb_trim($data['email']));
        if (! Auth::guard('web')->validate(['email' => $email, 'password' => $data['password']])) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $user = User::query()->where('email', $email)->firstOrFail();
        $token = $user->createToken($data['device_name'], ['*'], now()->addDays((int) config('rentclause.device_token_days')));
        $token->accessToken->forceFill(['platform' => $data['platform']])->save();

        return (new DeviceResource($token->accessToken->refresh()))
            ->additional(['token' => $token->plainTextToken])
            ->response()
            ->setStatusCode(201);
    }
}
