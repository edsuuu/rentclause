<?php

declare(strict_types=1);

use App\Domain\LeaseStatus;
use App\Domain\MaritalStatus;
use App\Domain\PropertyRegime;
use App\Domain\SignatoryRole;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\User;
use App\Notifications\TenantInvitation;
use App\Services\Invitations\AcceptInvitation;
use App\Services\Invitations\InviteGuarantor;
use App\Services\Leases\DraftLease;
use App\Services\Leases\LockVersion;
use App\Services\Leases\ManageGuarantor;
use App\Support\BusinessClock;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Rental;

beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    BusinessClock::fix('2027-01-10 10:00');
});

/**
 * O token só existe no e-mail do convidado.
 */
function tokenSentTo(string $email): string
{
    $token = '';
    Notification::assertSentOnDemand(TenantInvitation::class, function (TenantInvitation $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$token): bool {
        if ($notifiable->routes['mail'] !== $email) {
            return false;
        }

        $token = basename((string) parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_PATH));

        return true;
    });

    return $token;
}

function textOf(Lease $lease): string
{
    return implode(' ', array_column($lease->latestVersion()->firstOrFail()->contract()['clauses'], 'text'));
}

test('o fiador entra só pelo convite do e-mail, declara o estado civil e assina', function (): void {
    $lease = Rental::draft(['guarantee_type' => 'guarantor'])->lease()->firstOrFail();
    $guarantor = Rental::user('Fiador de Teste', isVerified: false);

    expect(fn () => app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail()))->toThrow(LeaseException::class, 'fiador aceitar');

    $invitation = app(InviteGuarantor::class)->invite($lease, SignatoryRole::Guarantor, $guarantor->email);
    expect($invitation->toArray())->not->toHaveKey('token_hash');
    app(AcceptInvitation::class)->accept(tokenSentTo($guarantor->email), $guarantor);

    $lease->refresh();
    expect($lease->guarantor_id)->toBe($guarantor->id)
        ->and($guarantor->refresh()->hasVerifiedEmail())->toBeTrue()
        ->and($lease->isReadableBy($guarantor))->toBeFalse()
        ->and(fn () => app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail()))->toThrow(LeaseException::class, 'estado civil');

    app(ManageGuarantor::class)->declare($lease, MaritalStatus::Divorced, null, $guarantor);
    $version = app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail());
    expect(array_values($version->signatories()))->toBe([SignatoryRole::Landlord, SignatoryRole::Tenant, SignatoryRole::Guarantor])
        ->and(textOf($lease))->toContain('Fiança prestada por Fiador de Teste')->toContain('divorciado');

    Rental::sign($version, $lease->landlord()->firstOrFail());
    Rental::sign($version, $lease->tenant()->firstOrFail());
    expect($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature);

    Rental::sign($version, $guarantor);
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active)
        ->and($lease->isReadableBy($guarantor))->toBeTrue()
        ->and($lease->isVisibleTo($guarantor))->toBeFalse();
});

test('fora da separação absoluta, o envio espera o cônjuge ou a cláusula da falta', function (): void {
    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::PartialCommunity);
    expect(fn () => app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail()))->toThrow(LeaseException::class, 'art. 1.647, III');

    app(ManageGuarantor::class)->waiveSpouse($lease);
    expect(textOf($lease))->toContain('não autorizou esta fiança')->toContain('art. 1.649');

    Rental::signAll(app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail()));
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active);
});

test('com o cônjuge convidado, o contrato só ativa com a assinatura dele', function (): void {
    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::UniversalCommunity);
    $spouse = Rental::user('Cônjuge de Teste');
    app(InviteGuarantor::class)->invite($lease, SignatoryRole::GuarantorSpouse, $spouse->email);
    app(AcceptInvitation::class)->accept(tokenSentTo($spouse->email), $spouse);

    $version = app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail());
    expect($version->signatories()[$spouse->id])->toBe(SignatoryRole::GuarantorSpouse)
        ->and(textOf($lease))->toContain('autoriza esta fiança');

    foreach ([$lease->landlord_id, $lease->tenant_id, $lease->guarantor_id] as $userId) {
        Rental::sign($version, User::query()->findOrFail($userId));
    }
    expect($lease->refresh()->status)->toBe(LeaseStatus::AwaitingSignature);

    Rental::sign($version, $spouse);
    expect($lease->refresh()->status)->toBe(LeaseStatus::Active);
});

test('separação absoluta não pede cônjuge, e mudar a declaração tira o cônjuge que já entrou', function (): void {
    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::AbsoluteSeparation);
    expect(fn () => app(InviteGuarantor::class)->invite($lease, SignatoryRole::GuarantorSpouse, 'conjuge@example.com'))->toThrow(InvitationException::class)
        ->and(fn () => app(ManageGuarantor::class)->waiveSpouse($lease))->toThrow(LeaseException::class);

    $guarantor = $lease->guarantor()->firstOrFail();
    app(ManageGuarantor::class)->declare($lease, MaritalStatus::Married, PropertyRegime::PartialCommunity, $guarantor);
    app(ManageGuarantor::class)->join($lease->refresh(), SignatoryRole::GuarantorSpouse, Rental::user('Cônjuge de Teste'));
    app(ManageGuarantor::class)->declare($lease, MaritalStatus::Widowed, null, $guarantor);

    expect($lease->refresh()->guarantor_spouse_id)->toBeNull()
        ->and($lease->guarantor_property_regime)->toBeNull();
    app(LockVersion::class)->lock($lease->latestVersion()->firstOrFail());
});

test('quem já está no contrato não vira fiador, e casado precisa dizer o regime', function (): void {
    $lease = Rental::draft(['guarantee_type' => 'guarantor'])->lease()->firstOrFail();
    foreach ([$lease->landlord()->firstOrFail(), $lease->tenant()->firstOrFail()] as $party) {
        expect(fn () => app(InviteGuarantor::class)->invite($lease, SignatoryRole::Guarantor, $party->email))->toThrow(InvitationException::class, 'já está no contrato')
            ->and(fn () => app(ManageGuarantor::class)->join($lease, SignatoryRole::Guarantor, $party))->toThrow(LeaseException::class);
    }

    $guarantor = Rental::user('Fiador de Teste');
    app(ManageGuarantor::class)->join($lease, SignatoryRole::Guarantor, $guarantor);
    expect(fn () => app(ManageGuarantor::class)->declare($lease, MaritalStatus::Married, null, $guarantor))->toThrow(LeaseException::class, 'regime de bens')
        ->and(fn () => app(ManageGuarantor::class)->declare($lease, MaritalStatus::Single, null, $lease->tenant()->firstOrFail()))->toThrow(LeaseException::class, 'Só o fiador');
});

test('o banco guarda uma garantia só, e trocar a fiança por caução tira o fiador', function (): void {
    $columns = array_filter(Schema::getColumns('leases'), fn (array $column): bool => str_contains($column['name'], 'guarantee'));
    expect($columns)->toHaveCount(1)->and(array_values($columns)[0])->toMatchArray(['name' => 'guarantee_type', 'nullable' => false]);

    $lease = Rental::guaranteed(MaritalStatus::Married, PropertyRegime::PartialCommunity);
    app(InviteGuarantor::class)->invite($lease, SignatoryRole::GuarantorSpouse, 'conjuge@example.com');
    app(DraftLease::class)->update($lease->latestVersion()->firstOrFail(), $lease->property()->firstOrFail(), $lease->tenant()->firstOrFail(), Rental::terms());

    $lease->refresh();
    expect([$lease->guarantor_id, $lease->guarantor_marital_status, $lease->guarantor_property_regime])->toBe([null, null, null])
        ->and(Invitation::query()->open()->count())->toBe(0)
        ->and($lease->latestVersion()->firstOrFail()->signatories())->toHaveCount(2);
});

test('fiador que o locador tirou perde o acesso, e o convite aberto deixa de valer', function (): void {
    $lease = Rental::guaranteed();
    $guarantor = $lease->guarantor()->firstOrFail();
    expect($guarantor->isGuarantor())->toBeTrue();

    app(ManageGuarantor::class)->remove($lease);
    app(InviteGuarantor::class)->invite($lease->refresh(), SignatoryRole::Guarantor, 'outro@example.com');
    $token = tokenSentTo('outro@example.com');
    app(ManageGuarantor::class)->remove($lease);

    expect($guarantor->refresh()->isGuarantor())->toBeFalse()
        ->and($lease->refresh()->isGuaranteedBy($guarantor))->toBeFalse()
        ->and(app(AcceptInvitation::class)->find($token))->toBeNull();
});
