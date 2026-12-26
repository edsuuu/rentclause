<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\Billing\GenerateCharges;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\SignVersion;
use App\Support\BusinessClock;
use Illuminate\Database\Seeder;

/**
 * Um contrato ativo desde o começo do mês passado, assinado naquele dia pelos serviços de verdade.
 */
final class LeaseSeeder extends Seeder
{
    public function __construct(
        private readonly DraftLease $draftLease,
        private readonly LockVersion $lockVersion,
        private readonly SignVersion $signVersion,
        private readonly GenerateCharges $generateCharges,
    ) {}

    public function run(): void
    {
        $property = Property::query()->where('name', PropertySeeder::RENTED)->firstOrFail();
        if (Lease::query()->where('property_id', $property->id)->exists()) {
            return;
        }

        $landlord = $property->landlord()->firstOrFail();
        $tenant = User::query()->where('email', UserSeeder::CURRENT_TENANT)->firstOrFail();
        $startsOn = BusinessClock::today()->startOfMonth()->subMonth();

        $version = BusinessClock::at($startsOn->toDateString().' 09:00', function () use ($property, $landlord, $tenant, $startsOn): LeaseVersion {
            $version = $this->lockVersion->lock($this->draftLease->create($property, $tenant, [
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $startsOn->addMonths(30)->subDay()->toDateString(),
                'due_day' => 10,
                'billing_mode' => 'postpaid',
                'guarantee_type' => 'deposit',
                'rent_cents' => 245_000,
                'condo_fee_cents' => 38_000,
                'property_tax_cents' => 12_750,
                'discount_cents' => 0,
                'deposit_cents' => 490_000,
                'exit_fine_rents' => 3,
                'adjustment_index' => 'ipca',
            ]));
            foreach ([$landlord, $tenant] as $user) {
                $this->signVersion->sign($version, (string) $version->content_sha256, $user, UserSeeder::PASSWORD, '203.0.113.10', 'Dados de demonstração');
            }

            return $version;
        });

        $this->generateCharges->forLease($version->lease()->firstOrFail());
    }
}
