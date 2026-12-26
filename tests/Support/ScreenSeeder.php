<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\ChargeStatus;
use App\Domain\InspectionKind;
use App\Domain\ManagerPermission;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\Billing\CancelCharge;
use App\Services\Billing\GenerateCharges;
use App\Services\Billing\RecordManualPayment;
use App\Services\Inspections\ManageInspection;
use App\Services\Invitations\InviteTenant;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\RequestExit;
use App\Services\Managers\ManageManagers;
use App\Services\Privacy\RecordConsent;
use App\Services\Properties\StorePropertyPhoto;
use App\Support\BusinessClock;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InspectionSeeder;
use Illuminate\Database\Seeder;

/**
 * Os estados que o teste de tela confere: conta vazia, muitos dados, texto comprido, atraso, tudo pago,
 * convite vencido e quem está nas duas áreas. Tudo fictício, criado pelos mesmos serviços das telas.
 */
final class ScreenSeeder extends Seeder
{
    private const string LONG_NAME = 'Apartamento 1204 da Torre das Quaresmeiras no Condomínio Parque dos Jacarandás';

    private int $people = 100;

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        $this->person('Nina Rocha', 'vazia@example.com');
        $this->house($this->property($this->owner('locador@example.com'), 'Sobrado da Rua dos Ipês'), '#c9b28a');

        $busy = $this->person('Cecília Andrade de Albuquerque Montenegro Vasconcelos', 'muitos@example.com');
        $this->busyLandlord($busy);

        $both = $this->person('Otávio Lins', 'ambos@example.com');
        $payer = $this->person('Davi Moura', 'pagante@example.com');
        $leaving = $this->lease($this->create($both, 'Casa da Vila Nova'), $payer, '2026-11-01', unpaid: 1);
        app(RequestExit::class)->request($leaving, BusinessClock::today()->addDays(45), false, $payer);
        $this->compared($leaving, $both, $payer);
        $owner = $this->person('Dora Meireles', 'dona@example.com');
        $this->create($owner, 'Casa da Figueira');
        $this->person('Saulo Prado', 'morador@example.com');
        $this->person('Elisa Prado', 'avalista@example.com');
        $this->lease($this->create($owner, 'Sala do Jardim'), $this->person('Lauro Pires', 'saindo@example.com'), '2026-10-01', unpaid: 0, terms: ['exit_fine_rents' => 3]);
        $this->lease($this->create($busy, 'Estúdio da Rua do Porto'), $both, '2026-10-01', unpaid: 1);

        $this->billing($this->person('Heitor Paz', 'recebe@example.com'), $this->person('Lívia Torres', 'emparte@example.com'));
        $offered = $this->person('Gilda Ramos', 'convitadm@example.com');
        app(ManageManagers::class)->invite($owner, $offered->email, [ManagerPermission::Finances]);
        $finances = $this->person('Noé Freitas', 'financeiro@example.com');
        app(ManageManagers::class)->accept(app(ManageManagers::class)->invite($busy, $finances->email, [ManagerPermission::Finances]), $finances);
        $this->person('Tomás Leal', 'apagar@example.com');

        $ending = $this->create($this->person('Olga Brandão', 'prazos@example.com'), 'Casa do Cajueiro');
        $this->lease($ending, $this->person('Caio Nunes', 'vencendo@example.com'), '2026-02-01', unpaid: 0, terms: ['ends_on' => '2027-01-31', 'adjustment_index' => 'ipca']);
    }

    /**
     * Uma cobrança em cada situação: paga com excedente e devolução, paga em parte e atrasada, cancelada e em aberto.
     */
    private function billing(User $landlord, User $tenant): void
    {
        $lease = $this->lease($this->create($landlord, 'Casa do Mirante'), $tenant, '2026-08-01', unpaid: 4, terms: ['fine_basis_points' => 200, 'monthly_interest_basis_points' => 100]);
        [$extra, $partial, $canceled] = $lease->charges()->where('status', ChargeStatus::Open)->orderBy('competence')->get()->all();
        BusinessClock::at("{$extra->due_on->toDateString()} 09:30", fn () => Rental::overpay($extra, $landlord, 15_000));
        app(RecordManualPayment::class)->record($partial, 80_000, $partial->due_on, 'Pago em dinheiro', $landlord);
        app(CancelCharge::class)->cancel($canceled, 'Mês combinado sem cobrança', $landlord);
    }

    /**
     * Entrada travada e saída com a mesma sala manchada, para a comparação lado a lado.
     */
    private function compared(Lease $lease, User $landlord, User $tenant): void
    {
        $seeder = app(InspectionSeeder::class);
        $entry = $seeder->fill($lease, InspectionKind::Entry, $landlord, [
            'Sala' => ['Pintura nova, sem marca.', '#d9c7a3', false],
            'Quarto dos fundos, com a janela que dá para o quintal' => ['Porta com chave. Vidro inteiro.', '#c3cfae', false],
        ]);
        app(ManageInspection::class)->accept($entry, $entry->revision, $landlord);
        app(ManageInspection::class)->accept($entry, $entry->revision, $tenant);
        $seeder->fill($lease, InspectionKind::Exit, $tenant, ['Sala' => ['Mancha de água na parede, ao lado da janela.', '#d9c7a3', true]]);
    }

    private function busyLandlord(User $landlord): void
    {
        $long = $this->create($landlord, self::LONG_NAME, 'Avenida Professor Doutor Sebastião Rodrigues de Carvalho Filho', 'Torre das Quaresmeiras, 12.º andar, apartamento 1204');
        foreach (['#8fa88c', '#b89a78', '#9aa7b8'] as $wall) {
            $this->house($long, $wall);
        }

        $late = $this->person('Maria Aparecida Fernandes de Oliveira Bittencourt', 'atrasada@example.com');
        $this->lease($long, $late, '2026-03-01', unpaid: 2, terms: ['rent_cents' => 1_285_000, 'condo_fee_cents' => 184_390, 'property_tax_cents' => 61_275, 'discount_cents' => 10_000]);
        $this->lease($this->create($landlord, 'Loja da Esquina'), $this->person('Iara Campos', 'emdia@example.com'), '2026-08-01', unpaid: 0);
        $this->lease($this->create($landlord, 'Casa dos Fundos'), $this->person('Renato Dias', 'renato@example.com'), '2026-09-01', unpaid: 1);

        $waiting = $this->person('Lia Prates', 'assinar@example.com');
        app(LockVersion::class)->lock($this->draft($this->create($landlord, 'Quitinete 7'), $waiting));
        $this->draft($this->create($landlord, 'Quitinete 8'), $waiting);

        BusinessClock::at('2026-12-20 09:00', fn () => app(InviteTenant::class)->invite($this->create($landlord, 'Quitinete 9'), 'convite.vencido@example.com', Rental::terms()));
        app(InviteTenant::class)->invite($this->property($landlord, 'Quitinete 7'), 'uma.pessoa.com.endereco.bem.comprido.de.verdade@correio.example.com', Rental::terms(['rent_cents' => 98_000]));
        app(InviteTenant::class)->invite($this->property($landlord, 'Quitinete 8'), 'convidada@example.com', Rental::terms(['rent_cents' => 98_000]));

        foreach (range(10, 24) as $number) {
            $this->create($landlord, "Quitinete {$number}");
        }
    }

    private function person(string $name, string $email): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'cpf' => Rental::cpf(++$this->people),
            'email' => $email,
            'password' => Rental::PASSWORD,
            'email_verified_at' => now()->subYear(),
        ])->save();

        app(RecordConsent::class)->accept($user);

        return $user->refresh();
    }

    private function owner(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function property(User $landlord, string $name): Property
    {
        return Property::query()->where('landlord_id', $landlord->id)->where('name', $name)->firstOrFail();
    }

    private function create(User $landlord, string $name, string $street = 'Rua do Porto', ?string $complement = null): Property
    {
        return Property::query()->create([
            'landlord_id' => $landlord->id,
            'name' => $name,
            'street' => $street,
            'street_number' => '210',
            'complement' => $complement,
            'district' => 'Centro',
            'city' => 'Cidade Exemplo',
            'state' => 'SP',
            'postal_code' => '00000000',
        ]);
    }

    private function draft(Property $property, User $tenant): LeaseVersion
    {
        return app(DraftLease::class)->create($property, $tenant, Rental::terms(['rent_cents' => 98_000]));
    }

    /**
     * Contrato assinado no primeiro dia, com todas as cobranças até hoje pagas, menos as $unpaid mais novas.
     *
     * @param  array<string, int|string>  $terms
     */
    private function lease(Property $property, User $tenant, string $startsOn, int $unpaid, array $terms = []): Lease
    {
        $lease = BusinessClock::at("{$startsOn} 09:00", function () use ($property, $tenant, $startsOn, $terms): Lease {
            $version = app(LockVersion::class)->lock(app(DraftLease::class)->create($property, $tenant, Rental::terms([
                'starts_on' => $startsOn, 'ends_on' => '2029-02-28', ...$terms,
            ])));
            Rental::sign($version, $property->landlord()->firstOrFail());
            Rental::sign($version, $tenant);

            return $version->lease()->firstOrFail();
        });
        app(GenerateCharges::class)->forLease($lease);

        $charges = $lease->charges()->where('status', ChargeStatus::Open)->orderBy('competence')->get();
        foreach ($charges->slice(0, $charges->count() - $unpaid) as $charge) {
            $paidOn = min($charge->due_on, BusinessClock::today())->toDateString();
            BusinessClock::at("{$paidOn} 09:30", fn () => Rental::pay($charge));
        }

        return $lease;
    }

    /**
     * Desenho simples de uma casa, no lugar de foto de alguém.
     */
    private function house(Property $property, string $wall): void
    {
        $image = imagecreatetruecolor(1200, 800);
        $color = fn (string $hex): int => (int) imagecolorallocate($image, ...array_map(hexdec(...), mb_str_split(mb_substr($hex, 1), 2)));
        imagefilledrectangle($image, 0, 0, 1200, 800, $color('#c4d6db'));
        imagefilledrectangle($image, 0, 620, 1200, 800, $color('#7f8f6a'));
        imagefilledrectangle($image, 300, 330, 900, 660, $color($wall));
        imagefilledpolygon($image, [250, 340, 600, 130, 950, 340], $color('#7a3b2c'));
        imagefilledrectangle($image, 540, 460, 660, 660, $color('#1b4332'));
        foreach ([370, 730] as $left) {
            imagefilledrectangle($image, $left, 430, $left + 100, 530, $color('#fbf6e9'));
        }
        ob_start();
        imagepng($image);
        app(StorePropertyPhoto::class)->store($property, (string) ob_get_clean());
    }
}
