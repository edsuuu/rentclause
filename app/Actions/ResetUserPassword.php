<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final class ResetUserPassword implements ResetsUserPasswords
{
    /**
     * Quem troca a senha pode ter perdido a conta: as sessões e os tokens de antes deixam de valer.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        $data = Validator::make($input, [
            'password' => ['required', 'string', 'confirmed', Password::min(10)],
        ])->validate();

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }, 3);
    }
}
