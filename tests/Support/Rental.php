<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\ManagerPermission;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use App\Gateways\FakeGateway;
use App\Models\Charge;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\LeaseVersion;
use App\Models\Property;
use App\Models\PropertyManager;
use App\Models\PropertyPhoto;
use App\Models\Receipt;
use App\Models\Signature;
use App\Models\User;
use App\Services\Billing\PaymentSync;
use App\Services\Billing\RecordManualPayment;
use App\Services\Billing\StartPayment;
use App\Services\Invitations\AcceptInvitation;
use App\Services\Invitations\InviteTenant;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Services\Leases\SignVersion;
use App\Services\Managers\ManageManagers;
use App\Services\Properties\StorePropertyPhoto;
use App\Support\BusinessClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

/**
 * Pessoas, imóveis e contratos fictícios, montados pelos mesmos serviços que as telas usam.
 */
final class Rental
{
    public const string PASSWORD = 'senha de teste';

    public const string INVITATION_TOKEN = 'convite-de-teste';

    private static int $people = 0;

    public static function user(string $name = 'Pessoa de Teste', bool $isVerified = true): User
    {
        $number = ++self::$people;
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'cpf' => self::cpf($number),
            'email' => "pessoa{$number}@example.com",
            'password' => self::PASSWORD,
            'email_verified_at' => $isVerified ? '2027-01-02 12:00:00' : null,
        ])->save();

        return $user->refresh();
    }

    public static function property(User $landlord): Property
    {
        return Property::query()->create([
            'landlord_id' => $landlord->id,
            'name' => 'Casa da Rua das Acácias',
            'street' => 'Rua das Acácias',
            'street_number' => '120',
            'complement' => null,
            'district' => 'Centro',
            'city' => 'Cidade Exemplo',
            'state' => 'SP',
            'postal_code' => '00000000',
        ]);
    }

    /**
     * Uma foto desenhada na hora, do tamanho pedido.
     */
    public static function photo(Property $property, int $width = 800, int $height = 600): PropertyPhoto
    {
        return app(StorePropertyPhoto::class)->store($property, self::photoContents($width, $height));
    }

    public static function photoContents(int $width = 80, int $height = 60): string
    {
        return (string) UploadedFile::fake()->image('foto.jpg', $width, $height)->getContent();
    }

    /**
     * Convida e aceita, como as duas pessoas fariam.
     *
     * @param  array<int, ManagerPermission>  $permissions
     */
    public static function manage(User $landlord, User $manager, array $permissions): PropertyManager
    {
        Notification::fake();
        $management = app(ManageManagers::class)->invite($landlord, $manager->email, $permissions);
        app(ManageManagers::class)->accept($management, $manager);

        return $management->refresh();
    }

    /**
     * O serviço nunca devolve o link. Aqui o token é trocado por um conhecido.
     */
    public static function invitation(User $landlord, string $email, string $token = self::INVITATION_TOKEN): Invitation
    {
        $invitation = app(InviteTenant::class)->invite(self::property($landlord), $email, self::terms());
        $invitation->update(['token_hash' => InviteTenant::hash($token)]);

        return $invitation;
    }

    /**
     * Aceita como quem abriu o link do e-mail, com o token trocado por um conhecido.
     */
    public static function acceptInvitation(User $guest): Lease
    {
        $invitation = Invitation::query()->open()->where('email', $guest->email)->sole();
        $invitation->update(['token_hash' => InviteTenant::hash(self::INVITATION_TOKEN)]);

        return app(AcceptInvitation::class)->accept(self::INVITATION_TOKEN, $guest);
    }

    /**
     * Com caução, dois aluguéis de depósito, a não ser que o teste diga outro valor.
     *
     * @param  array<string, bool|int|string>  $changes
     * @return array<string, bool|int|string>
     */
    public static function terms(array $changes = []): array
    {
        $terms = [
            'starts_on' => '2027-01-01',
            'ends_on' => '2029-06-30',
            'due_day' => 5,
            'billing_mode' => 'postpaid',
            'guarantee_type' => 'deposit',
            'rent_cents' => 185_000,
            'condo_fee_cents' => 0,
            'property_tax_cents' => 0,
            'discount_cents' => 0,
            ...$changes,
        ];

        return $terms['guarantee_type'] === 'deposit' ? ['deposit_cents' => 2 * (int) $terms['rent_cents'], ...$terms] : $terms;
    }

    /**
     * @param  array<string, bool|int|string>  $changes
     */
    public static function draft(array $changes = [], ?User $landlord = null, ?User $tenant = null): LeaseVersion
    {
        $landlord ??= self::user('Locador de Teste');
        $tenant ??= self::user('Locatário de Teste');

        return app(DraftLease::class)->create(self::property($landlord), $tenant, self::terms($changes));
    }

    /**
     * @param  array<string, bool|int|string>  $changes
     */
    public static function sent(array $changes = [], ?User $landlord = null, ?User $tenant = null): LeaseVersion
    {
        return app(LockVersion::class)->lock(self::draft($changes, $landlord, $tenant));
    }

    /**
     * @param  array<string, bool|int|string>  $changes
     */
    public static function active(array $changes = [], ?User $landlord = null, ?User $tenant = null): Lease
    {
        $version = self::sent($changes, $landlord, $tenant);
        $lease = $version->lease()->firstOrFail();
        self::sign($version, $lease->landlord()->firstOrFail());
        self::sign($version, $lease->tenant()->firstOrFail());

        return $lease->refresh();
    }

    /**
     * Rascunho com fiança em que o fiador já aceitou o convite e declarou o estado civil.
     *
     * @param  array<string, bool|int|string>  $changes
     */
    public static function guaranteed(MaritalStatus $maritalStatus = MaritalStatus::Single, ?PropertyRegime $regime = null, array $changes = []): Lease
    {
        $lease = self::draft(['guarantee_type' => 'guarantor', ...$changes])->lease()->firstOrFail();
        $guarantor = self::user('Fiador de Teste');
        app(ManageGuarantor::class)->join($lease, SignatoryRole::Guarantor, $guarantor);

        return app(ManageGuarantor::class)->declare($lease, $maritalStatus, $regime, $guarantor);
    }

    /**
     * Todos os que precisam assinar a versão, na ordem do contrato.
     */
    public static function signAll(LeaseVersion $version): LeaseVersion
    {
        foreach (array_keys($version->signatories()) as $userId) {
            self::sign($version, User::query()->findOrFail($userId));
        }

        return $version->refresh();
    }

    public static function sign(LeaseVersion $version, User $user): Signature
    {
        return app(SignVersion::class)->sign($version, (string) $version->content_sha256, $user, self::PASSWORD, '203.0.113.7', 'Navegador de teste');
    }

    /**
     * Paga pelo simulador e devolve o recibo.
     */
    public static function pay(Charge $charge): Receipt
    {
        $paymentRequest = app(StartPayment::class)->start($charge);
        $gateway = app(FakeGateway::class);
        $gateway->pay((string) $paymentRequest->provider_payment_id);
        app(PaymentSync::class)->receive($gateway->readWebhook($gateway->signedNotice((string) $paymentRequest->provider_payment_id, "evento-{$paymentRequest->id}")));

        return Receipt::query()->whereRelation('payment', 'charge_id', $charge->id)->firstOrFail();
    }

    /**
     * Contrato de 1º de janeiro de 2027 com multa de 2% e juros de 1% ao mês. Vence todo dia 5.
     *
     * @param  array<string, bool|int|string>  $changes
     */
    public static function withLateFees(array $changes = [], ?User $landlord = null): Lease
    {
        return self::active(['fine_basis_points' => 200, 'monthly_interest_basis_points' => 100, ...$changes], $landlord);
    }

    /**
     * Paga no simulador, sem entregar o aviso, e devolve o identificador do pagamento.
     */
    public static function payAtBank(Charge $charge, ?int $partialCents = null): string
    {
        $paymentId = (string) app(StartPayment::class)->start($charge, $partialCents)->provider_payment_id;
        app(FakeGateway::class)->pay($paymentId);

        return $paymentId;
    }

    /**
     * O locatário paga o código inteiro no banco e o locador dá baixa em parte antes de o aviso chegar: a parte vira
     * excedente.
     */
    public static function overpay(Charge $charge, User $landlord, int $extraCents): void
    {
        $paymentId = self::payAtBank($charge);
        app(RecordManualPayment::class)->record($charge, $extraCents, BusinessClock::today(), 'Pago em dinheiro', $landlord);
        app(PaymentSync::class)->syncProviderPayment($paymentId);
    }

    /**
     * CPF com dígito válido, numa faixa que não é de ninguém.
     */
    public static function cpf(int $number): string
    {
        $digits = mb_str_pad((string) $number, 9, '0', STR_PAD_LEFT);
        foreach ([10, 11] as $weight) {
            $sum = 0;
            foreach (mb_str_split($digits) as $index => $digit) {
                $sum += (int) $digit * ($weight - $index);
            }
            $digits .= (string) ($sum * 10 % 11 % 10);
        }

        return $digits;
    }
}
