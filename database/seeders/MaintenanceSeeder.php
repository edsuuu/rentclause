<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\MaintenanceStatus;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Services\Maintenance\ManageMaintenance;
use Illuminate\Database\Seeder;

/**
 * Um chamado em andamento, com foto e conversa, e um resolvido, os dois do sobrado.
 */
final class MaintenanceSeeder extends Seeder
{
    public function __construct(private readonly ManageMaintenance $manageMaintenance) {}

    public function run(): void
    {
        $lease = Lease::query()->whereRelation('property', 'name', PropertySeeder::RENTED)->firstOrFail();
        if (MaintenanceRequest::query()->where('lease_id', $lease->id)->exists()) {
            return;
        }

        $landlord = $lease->landlord()->firstOrFail();
        $tenant = $lease->tenant()->firstOrFail();

        $outlet = $this->manageMaintenance->open($lease, $tenant, 'Tomada da sala solta', 'A tomada ao lado da janela saiu da parede.');
        $this->manageMaintenance->reply($outlet, $landlord, 'O eletricista vai na quinta de manhã.');
        $this->manageMaintenance->changeStatus($outlet, MaintenanceStatus::Resolved, $landlord);

        $leak = $this->manageMaintenance->open($lease, $tenant, 'Mancha de água na parede da cozinha', 'Apareceu depois da chuva de ontem e está crescendo.', InspectionSeeder::roomPhoto('#b9c9c2', true));
        $this->manageMaintenance->changeStatus($leak, MaintenanceStatus::InProgress, $landlord);
        $this->manageMaintenance->reply($leak, $landlord, "Obrigada pela foto. Vou pedir para olharem o telhado.\nPode ser de manhã?");
    }
}
