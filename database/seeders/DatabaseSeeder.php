<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Dados fictícios. Rodar de novo não repete nada.
 */
final class DatabaseSeeder extends Seeder
{
    /** Cada área entrega o próprio arquivo; o que ainda não existe é pulado. */
    private const array SEEDERS = [
        'UserSeeder', 'PropertySeeder', 'LeaseSeeder', 'PhotoSeeder', 'BillingSeeder',
        'InspectionSeeder', 'MaintenanceSeeder', 'ManagerSeeder', 'LifecycleSeeder',
    ];

    public function run(): void
    {
        foreach (self::SEEDERS as $name) {
            $seeder = __NAMESPACE__.'\\'.$name;
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}
