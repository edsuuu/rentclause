<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class UserSeeder extends Seeder
{
    public const string LANDLORD = 'locador@example.com';

    /** Sem contrato: é quem assina o primeiro na demonstração. */
    public const string NEW_TENANT = 'locatario@example.com';

    public const string CURRENT_TENANT = 'moradora@example.com';

    /** Só para ambiente local e de teste. */
    public const string PASSWORD = 'senha de teste';

    public function run(): void
    {
        $people = [
            self::LANDLORD => ['Helena Prado', '00000000191'],
            self::NEW_TENANT => ['Bruno Sales', '00000000272'],
            self::CURRENT_TENANT => ['Clara Nunes Teles', '00000000353'],
        ];

        foreach ($people as $email => [$name, $cpf]) {
            User::query()
                ->firstOrNew(['email' => $email])
                ->forceFill(['name' => $name, 'cpf' => $cpf, 'password' => self::PASSWORD, 'email_verified_at' => now()->subYear()])
                ->save();
        }
    }
}
