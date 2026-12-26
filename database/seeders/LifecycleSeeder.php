<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\ChargeStatus;
use App\Domain\EndReason;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\RecordManualPayment;
use App\Services\Leases\ApplyAdjustment;
use App\Services\Leases\DraftAddendum;
use App\Services\Leases\DraftLease;
use App\Services\Leases\EndLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Services\Leases\SendSettlement;
use App\Services\Leases\SignVersion;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * A vida de um contrato em quatro imóveis: reajustado e com renovação para assinar, encerrado com acerto enviado,
 * rascunho com fiador casado e contrato esperando o fiador e o cônjuge. Tudo passa pelos serviços de verdade.
 */
final class LifecycleSeeder extends Seeder
{
    public const string ADJUSTED = 'Casa do Bosque';

    public const string ENDED = 'Quitinete da Praça';

    public const string WITHOUT_SPOUSE = 'Casa da Ladeira';

    public const string AWAITING_GUARANTOR = 'Apartamento 12 do Edifício Ingá';

    public function __construct(
        private readonly DraftLease $draftLease,
        private readonly LockVersion $lockVersion,
        private readonly SignVersion $signVersion,
        private readonly GenerateCharges $generateCharges,
        private readonly RecordManualPayment $recordManualPayment,
        private readonly ManageGuarantor $manageGuarantor,
        private readonly ApplyAdjustment $applyAdjustment,
        private readonly DraftAddendum $draftAddendum,
        private readonly EndLease $endLease,
        private readonly SendSettlement $sendSettlement,
    ) {}

    public function run(): void
    {
        $landlord = $this->person(UserSeeder::LIFECYCLE_LANDLORD);
        if ($landlord->landlordLeases()->exists()) {
            return;
        }

        $tenant = $this->person(UserSeeder::LIFECYCLE_TENANT);
        $month = BusinessClock::today()->startOfMonth();
        $this->adjusted($landlord, $tenant, $month->subMonths(14));
        $this->ended($landlord, $tenant, $month->subMonths(22), $month->subDays(12));

        $guaranteedTenant = $this->person(UserSeeder::GUARANTEED_TENANT);
        $this->guaranteed($this->property($landlord, self::WITHOUT_SPOUSE, 'Ladeira das Flores', '77'), $guaranteedTenant, $month->addMonth());
        $this->awaitingGuarantor($landlord, $guaranteedTenant, $month->addMonth());
    }

    /**
     * Aluguel reajustado no aniversário e aditivo de renovação que falta o locatário assinar.
     */
    private function adjusted(User $landlord, User $tenant, CarbonImmutable $startsOn): void
    {
        $lease = $this->signed($this->property($landlord, self::ADJUSTED, 'Rua do Bosque', '310'), $tenant, $startsOn, 198_000);
        $anniversary = $startsOn->addYear();
        BusinessClock::at($anniversary->subDays(20)->toDateString().' 10:00', fn () => $this->applyAdjustment->apply($lease, 483, $anniversary, $landlord));
        $this->pay($lease->refresh(), $landlord, unpaid: 1);

        $addendum = $this->lockVersion->lock($this->draftAddendum->create($lease, [
            'ends_on' => $lease->ends_on->addDay()->addYear()->subDay()->toDateString(),
            'other' => 'O locatário pode ter um animal de pequeno porte e responde pelos danos que ele causar.',
        ]));
        $this->sign($addendum, $landlord);
    }

    /**
     * O locatário saiu antes do prazo, com aviso. O acerto foi enviado e ainda não teve resposta.
     */
    private function ended(User $landlord, User $tenant, CarbonImmutable $startsOn, CarbonImmutable $keysReturnedOn): void
    {
        $lease = $this->signed($this->property($landlord, self::ENDED, 'Praça das Mangueiras', '15'), $tenant, $startsOn, 112_000);
        BusinessClock::at($keysReturnedOn->toDateString().' 16:00', fn () => $this->endLease->end($lease, EndReason::Vacated, $keysReturnedOn, $landlord, noticedOn: $keysReturnedOn->subDays(35)));
        $this->pay($lease->refresh(), $landlord, unpaid: 1);
        $this->sendSettlement->send($lease, 28_000, 'Porta do armário da cozinha quebrada e um vidro trincado na sala.', 241_390, $landlord);
    }

    private function awaitingGuarantor(User $landlord, User $tenant, CarbonImmutable $startsOn): void
    {
        $lease = $this->guaranteed($this->property($landlord, self::AWAITING_GUARANTOR, 'Rua do Ingá', '900'), $tenant, $startsOn);
        $this->manageGuarantor->join($lease, SignatoryRole::GuarantorSpouse, $this->person(UserSeeder::GUARANTOR_SPOUSE));
        $version = $this->lockVersion->lock($lease->latestVersion()->firstOrFail());
        $this->sign($version, $landlord);
        $this->sign($version, $tenant);
    }

    /**
     * Rascunho com fiador casado fora da separação absoluta, ainda sem o cônjuge.
     */
    private function guaranteed(Property $property, User $tenant, CarbonImmutable $startsOn): Lease
    {
        $guarantor = $this->person(UserSeeder::GUARANTOR);
        $lease = $this->draftLease->create($property, $tenant, $this->terms($startsOn, 164_000, 'guarantor'))->lease()->firstOrFail();
        $this->manageGuarantor->join($lease, SignatoryRole::Guarantor, $guarantor);

        return $this->manageGuarantor->declare($lease, MaritalStatus::Married, PropertyRegime::PartialCommunity, $guarantor);
    }

    private function signed(Property $property, User $tenant, CarbonImmutable $startsOn, int $rentCents): Lease
    {
        return BusinessClock::at($startsOn->toDateString().' 09:00', function () use ($property, $tenant, $startsOn, $rentCents): Lease {
            $version = $this->lockVersion->lock($this->draftLease->create($property, $tenant, $this->terms($startsOn, $rentCents, 'deposit')));
            $this->sign($version, $property->landlord()->firstOrFail());
            $this->sign($version, $tenant);

            return $version->lease()->firstOrFail();
        });
    }

    /**
     * @return array{starts_on: string, ends_on: string, due_day: int, billing_mode: string, guarantee_type: string, rent_cents: int, condo_fee_cents: int, property_tax_cents: int, discount_cents: int, deposit_cents: int, fine_basis_points: int, monthly_interest_basis_points: int, exit_fine_rents: int, adjustment_index: string}
     */
    private function terms(CarbonImmutable $startsOn, int $rentCents, string $guaranteeType): array
    {
        return [
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $startsOn->addMonths(30)->subDay()->toDateString(),
            'due_day' => 5,
            'billing_mode' => 'postpaid',
            'guarantee_type' => $guaranteeType,
            'rent_cents' => $rentCents,
            'condo_fee_cents' => 21_000,
            'property_tax_cents' => 0,
            'discount_cents' => 0,
            'deposit_cents' => $guaranteeType === 'deposit' ? 2 * $rentCents : 0,
            'fine_basis_points' => 200,
            'monthly_interest_basis_points' => 100,
            'exit_fine_rents' => 3,
            'adjustment_index' => 'ipca',
        ];
    }

    private function sign(LeaseVersion $version, User $user): void
    {
        $this->signVersion->sign($version, (string) $version->content_sha256, $user, UserSeeder::PASSWORD, '203.0.113.10', 'Dados de demonstração');
    }

    /**
     * Baixa manual no vencimento de cada mês, menos nos $unpaid mais novos.
     */
    private function pay(Lease $lease, User $landlord, int $unpaid): void
    {
        $this->generateCharges->forLease($lease);
        $charges = $lease->charges()->where('status', ChargeStatus::Open)->orderBy('competence')->get();
        foreach ($charges->slice(0, max(0, $charges->count() - $unpaid)) as $charge) {
            $paidOn = min($charge->due_on, BusinessClock::today());
            BusinessClock::at($paidOn->toDateString().' 10:00', fn () => $this->recordManualPayment->record($charge, $charge->total_cents, $paidOn, 'Depósito na conta', $landlord));
        }
    }

    private function person(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function property(User $landlord, string $name, string $street, string $number): Property
    {
        return Property::query()->create([
            'landlord_id' => $landlord->id,
            'name' => $name,
            'street' => $street,
            'street_number' => $number,
            'district' => 'Vila Exemplo',
            'city' => 'Cidade Exemplo',
            'state' => 'SP',
            'postal_code' => '00000000',
        ]);
    }
}
