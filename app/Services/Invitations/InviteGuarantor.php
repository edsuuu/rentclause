<?php

declare(strict_types=1);

namespace App\Services\Invitations;

use App\Domain\GuaranteeType;
use App\Domain\LeaseRules;
use App\Domain\LeaseStatus;
use App\Domain\SignatoryRole;
use App\Exceptions\InvitationException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Support\BusinessClock;
use Illuminate\Support\Str;

/**
 * Convida o fiador, ou o cônjuge dele, para um rascunho que já existe. Vale a regra do locatário: o link só sai por
 * e-mail, e quem convida nunca o vê.
 */
final class InviteGuarantor
{
    public function __construct(private readonly InviteTenant $inviteTenant) {}

    /**
     * @throws InvitationException
     */
    public function invite(Lease $lease, SignatoryRole $role, string $email): Invitation
    {
        $this->assertCanInvite($lease, $role, $email);

        Invitation::query()->open()->where('lease_id', $lease->id)->where('role', $role)->update(['canceled_at' => BusinessClock::now()]);
        $invitation = Invitation::query()->create([
            'landlord_id' => $lease->landlord_id,
            'property_id' => $lease->property_id,
            'lease_id' => $lease->id,
            'role' => $role,
            'email' => $email,
            'terms' => [],
            'token_hash' => InviteTenant::hash(Str::random(64)),
            'expires_at' => BusinessClock::now()->addDays(InviteTenant::VALID_DAYS),
        ]);

        return $this->inviteTenant->resend($invitation);
    }

    /**
     * @throws InvitationException
     */
    private function assertCanInvite(Lease $lease, SignatoryRole $role, string $email): void
    {
        $isDraft = $lease->status === LeaseStatus::Draft && $lease->guarantee_type === GuaranteeType::Guarantor;
        $isVacant = match ($role) {
            SignatoryRole::Guarantor => is_null($lease->guarantor_id),
            SignatoryRole::GuarantorSpouse => is_null($lease->guarantor_spouse_id)
                && ! is_null($lease->guarantor_marital_status)
                && LeaseRules::needsSpouse($lease->guarantor_marital_status, $lease->guarantor_property_regime),
            default => false,
        };
        if (! $isDraft || ! $isVacant) {
            throw new InvitationException('Este contrato não está esperando esta pessoa.');
        }

        $taken = [$lease->landlord()->firstOrFail()->email, $lease->tenant()->firstOrFail()->email, $lease->guarantor()->first()?->email];
        if (in_array($email, $taken, true)) {
            throw new InvitationException('Este e-mail é de quem já está no contrato. Convide outra pessoa.');
        }
    }
}
