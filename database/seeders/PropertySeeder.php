<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;

final class PropertySeeder extends Seeder
{
    public const string RENTED = 'Sobrado da Rua dos Ipês';

    public const string VACANT = 'Apartamento 32 do Edifício Aroeira';

    public function run(): void
    {
        $landlord = User::query()->where('email', UserSeeder::LANDLORD)->firstOrFail();
        $addresses = [
            self::RENTED => ['Rua dos Ipês', '48', null, 'Jardim Exemplo'],
            self::VACANT => ['Avenida das Aroeiras', '1200', 'Apto. 32', 'Centro'],
        ];

        foreach ($addresses as $name => [$street, $number, $complement, $district]) {
            Property::query()->updateOrCreate(['landlord_id' => $landlord->id, 'name' => $name], [
                'street' => $street,
                'street_number' => $number,
                'complement' => $complement,
                'district' => $district,
                'city' => 'Cidade Exemplo',
                'state' => 'SP',
                'postal_code' => '00000000',
            ]);
        }
    }
}
