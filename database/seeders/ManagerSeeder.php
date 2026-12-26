<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\ManagerPermission;
use App\Models\User;
use App\Services\Managers\ManageManagers;
use Illuminate\Database\Seeder;

/**
 * Uma administradora com chamados e contratos, e um convite de financeiro que ninguém respondeu.
 */
final class ManagerSeeder extends Seeder
{
    public function __construct(private readonly ManageManagers $manageManagers) {}

    public function run(): void
    {
        $landlord = User::query()->where('email', UserSeeder::LANDLORD)->firstOrFail();
        if ($landlord->managers()->exists()) {
            return;
        }

        $administrator = User::query()->where('email', UserSeeder::ADMINISTRATOR)->firstOrFail();
        $management = $this->manageManagers->invite($landlord, $administrator->email, [ManagerPermission::Maintenance, ManagerPermission::Leases]);
        $this->manageManagers->accept($management, $administrator);
        $this->manageManagers->invite($landlord, 'contadora@example.com', [ManagerPermission::Finances]);
    }
}
