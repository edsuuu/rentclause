<?php

declare(strict_types=1);

namespace App\Services\Invitations;

use App\Domain\InvitationStatus;
use App\Domain\LeaseRuleViolation;
use App\Domain\SignatoryRole;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\User;
use App\Services\Leases\DraftLease;
use App\Services\Leases\ManageGuarantor;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;
use SensitiveParameter;

final class AcceptInvitation
{
    public function __construct(
        private readonly DraftLease $draftLease,
        private readonly ManageGuarantor $manageGuarantor,
    ) {}

    /**
     * Convite que não existe, venceu, foi usado ou foi cancelado dá a mesma resposta: nulo.
     */
    public function find(#[SensitiveParameter] string $token): ?Invitation
    {
        $invitation = Invitation::query()->where('token_hash', InviteTenant::hash($token))->first();

        return in_array($invitation?->status(), [InvitationStatus::Pending, InvitationStatus::NotSent], true) ? $invitation : null;
    }

    public function isFor(Invitation $invitation, User $user): bool
    {
        return $invitation->email === $user->email;
    }

    /**
     * Quem tem o link lê a caixa daquele e-mail: por isso o aceite confirma o e-mail da conta. O UPDATE
     * condicional vem primeiro, para o segundo aceite simultâneo não criar outro rascunho.
     *
     * @throws InvitationException
     * @throws LeaseException
     * @throws LeaseRuleViolation
     * @throws JsonException
     */
    public function accept(#[SensitiveParameter] string $token, User $user): Lease
    {
        $invitation = $this->find($token);
        if (is_null($invitation) || ! $this->isFor($invitation, $user)) {
            throw new InvitationException('Este convite não vale para esta conta.');
        }

        $lease = DB::transaction(function () use ($invitation, $user): Lease {
            $affectedRows = Invitation::query()
                ->whereKey($invitation->id)
                ->where('token_hash', $invitation->token_hash)
                ->open()
                ->update(['used_at' => BusinessClock::now(), 'user_id' => $user->id]);
            if ($affectedRows === 0) {
                throw new InvitationException('Este convite já foi usado.');
            }

            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => BusinessClock::now()])->save();
            }

            // Lido de novo: o locador pode ter mudado as condições depois de a pessoa abrir o link.
            $current = Invitation::query()->with('property')->findOrFail($invitation->id);
            if ($current->role !== SignatoryRole::Tenant) {
                return $this->manageGuarantor->join($current->lease()->firstOrFail(), $current->role, $user);
            }

            $version = $this->draftLease->create($current->property()->firstOrFail(), $user, $current->terms);
            $current->update(['lease_id' => $version->lease_id]);

            return $version->lease()->firstOrFail();
        }, 3);
        Log::channel('leases')->info('[INFO] convite aceito', ['invitation_id' => $invitation->id, 'lease_id' => $lease->id]);

        return $lease;
    }
}
