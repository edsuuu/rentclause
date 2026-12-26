<?php

declare(strict_types=1);

namespace App\Actions;

use App\Domain\Cpf;
use App\Models\User;
use App\Services\Privacy\RecordConsent;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly RecordConsent $recordConsent) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $input['email'] = is_string($input['email'] ?? null) ? mb_strtolower(mb_trim($input['email'])) : null;
        $input['cpf'] = is_string($input['cpf'] ?? null) ? Cpf::normalize($input['cpf']) ?? $input['cpf'] : null;

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'cpf' => [
                'bail', 'required', 'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_null(Cpf::normalize((string) $value))) {
                        $fail('Confira o CPF: os dígitos não batem.');
                    }
                },
                Rule::unique('users', 'cpf'),
            ],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::min(10)],
            'privacy' => ['accepted'],
        ], ['privacy.accepted' => 'Marque que leu o aviso de privacidade.'])->validate();

        return DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => mb_trim($data['name']),
                'cpf' => $data['cpf'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $this->recordConsent->accept($user);

            return $user;
        }, 3);
    }
}
