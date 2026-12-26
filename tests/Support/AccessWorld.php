<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\InspectionKind;
use App\Domain\ManagerPermission;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\Document;
use App\Models\InspectionPhoto;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\MaintenanceMessage;
use App\Models\PaymentRequest;
use App\Models\Property;
use App\Models\PropertyPhoto;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Billing\StartPayment;
use App\Services\Inspections\ManageInspection;
use App\Services\Maintenance\ManageMaintenance;
use App\Services\Managers\ManageManagers;
use App\Support\BusinessClock;
use Closure;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;

/**
 * As pessoas e os registros da matriz de acesso. Cada registro nasce no primeiro uso, pelo dono dele.
 */
final class AccessWorld
{
    /** @var array<string, mixed> */
    private array $made = [];

    /**
     * @param  array<string, Closure(AccessWorld): User>  $extraPersonas  pessoas que outra área acrescenta
     */
    public function __construct(private readonly array $extraPersonas = [])
    {
        BusinessClock::fix('2027-02-10 09:00');
    }

    public function person(string $persona): User
    {
        return $this->once("person:{$persona}", fn (): User => match ($persona) {
            'landlord' => Rental::user('Locador de Teste'),
            'tenant' => Rental::user('Locatário de Teste'),
            'other-landlord' => Rental::active()->landlord()->firstOrFail(),
            'other-tenant' => Rental::active()->tenant()->firstOrFail(),
            default => ($this->extraPersonas[$persona] ?? throw new LogicException("Pessoa {$persona} fora da matriz."))($this),
        });
    }

    /**
     * Contrato ativo com janeiro pago e fevereiro em aberto.
     */
    public function lease(): Lease
    {
        return $this->once('lease', fn (): Lease => Rental::active(landlord: $this->person('landlord'), tenant: $this->person('tenant')));
    }

    public function draft(): LeaseVersion
    {
        return $this->once('draft', fn (): LeaseVersion => Rental::draft(landlord: $this->person('landlord'), tenant: $this->person('tenant')));
    }

    public function sent(): LeaseVersion
    {
        return $this->once('sent', fn (): LeaseVersion => Rental::sent(landlord: $this->person('landlord'), tenant: $this->person('tenant')));
    }

    public function charge(): Charge
    {
        return $this->lease()->charges()->where('competence', '2027-02')->sole();
    }

    public function receipt(): Receipt
    {
        return $this->once('receipt', fn (): Receipt => Rental::pay($this->lease()->charges()->where('competence', '2027-01')->sole()));
    }

    public function document(): Document
    {
        return Document::query()->where('lease_id', $this->lease()->id)->sole();
    }

    public function paymentRequest(): PaymentRequest
    {
        return $this->once('paymentRequest', fn (): PaymentRequest => app(StartPayment::class)->start($this->charge()));
    }

    public function property(): Property
    {
        return $this->once('property', fn (): Property => Rental::property($this->person('landlord')));
    }

    public function photo(): PropertyPhoto
    {
        return $this->once('photo', fn (): PropertyPhoto => Rental::photo($this->property()));
    }

    /**
     * Convite do locador para a pessoa "invited" da matriz.
     */
    public function invitation(): Invitation
    {
        return $this->once('invitation', fn (): Invitation => Rental::invitation($this->person('landlord'), $this->person('invited')->email));
    }

    public function inspectionPhoto(): InspectionPhoto
    {
        return $this->once('inspectionPhoto', function (): InspectionPhoto {
            $room = app(ManageInspection::class)->addRoom(app(ManageInspection::class)->start($this->lease(), InspectionKind::Entry, $this->person('landlord')), 'Sala');

            return app(ManageInspection::class)->addPhoto($room, Rental::photoContents(), $this->person('landlord'));
        });
    }

    public function maintenanceMessage(): MaintenanceMessage
    {
        return $this->once('maintenanceMessage', fn (): MaintenanceMessage => app(ManageMaintenance::class)
            ->open($this->lease(), $this->person('tenant'), 'Torneira pingando', 'Pinga dia e noite.', Rental::photoContents())
            ->messages()->sole());
    }

    /**
     * Quem recebeu do locador só esta permissão, ou todas e depois perdeu.
     */
    public function manager(?ManagerPermission $permission): User
    {
        $manager = Rental::user('Administrador de Teste');
        $management = Rental::manage($this->person('landlord'), $manager, is_null($permission) ? ManagerPermission::cases() : [$permission]);
        if (is_null($permission)) {
            app(ManageManagers::class)->revoke($management, $this->person('landlord'));
        }

        return $manager;
    }

    public function device(): PersonalAccessToken
    {
        return $this->once('device', fn (): PersonalAccessToken => $this->person('landlord')->createToken('Aparelho')->accessToken);
    }

    public function gateway(): FakeGateway
    {
        return app(FakeGateway::class);
    }

    private function once(string $key, Closure $make): mixed
    {
        return $this->made[$key] ??= $make();
    }
}
