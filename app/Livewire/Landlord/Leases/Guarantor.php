<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\InvitationStatus;
use App\Domain\LeaseRules;
use App\Domain\LeaseRuleViolation;
use App\Domain\SignatoryRole;
use App\Exceptions\InvitationException;
use App\Exceptions\LeaseException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Services\Invitations\InviteGuarantor;
use App\Services\Invitations\InviteTenant;
use App\Services\Leases\ManageGuarantor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * O fiador do rascunho, visto pelo locador: convidar, acompanhar, chamar o cônjuge ou seguir sem ele.
 */
final class Guarantor extends Component
{
    #[Locked]
    public int $leaseId;

    public string $guarantorEmail = '';

    public function mount(Lease $lease): void
    {
        Gate::authorize('update', $lease);
        $this->leaseId = $lease->id;
    }

    public function invite(InviteGuarantor $inviteGuarantor): void
    {
        $this->guarantorEmail = mb_strtolower(mb_trim($this->guarantorEmail));
        $this->validate(['guarantorEmail' => ['required', 'string', 'email', 'max:255']]);
        $this->send($inviteGuarantor, $this->guarantorEmail);
    }

    public function resend(InviteGuarantor $inviteGuarantor): void
    {
        $this->send($inviteGuarantor, $this->invitation($this->lease())->email ?? abort(404));
    }

    public function cancelInvitation(InviteTenant $inviteTenant): void
    {
        try {
            $inviteTenant->cancel($this->invitation($this->lease()) ?? abort(404));
        } catch (InvitationException $exception) {
            $this->addError('guarantor', $exception->getMessage());
        }
    }

    /**
     * @throws JsonException
     */
    public function waiveSpouse(ManageGuarantor $manageGuarantor): void
    {
        $this->change(fn (Lease $lease): Lease => $manageGuarantor->waiveSpouse($lease));
    }

    /**
     * @throws JsonException
     */
    public function remove(ManageGuarantor $manageGuarantor): void
    {
        $this->change(fn (Lease $lease): Lease => $manageGuarantor->remove($lease));
    }

    /**
     * @param  callable(Lease): Lease  $change
     */
    private function change(callable $change): void
    {
        try {
            $change($this->lease());
            $this->dispatch('guarantor-changed');
        } catch (LeaseException|LeaseRuleViolation $exception) {
            $this->addError('guarantor', $exception->getMessage());
        }
    }

    private function send(InviteGuarantor $inviteGuarantor, string $email): void
    {
        try {
            $lease = $this->lease();
            $inviteGuarantor->invite($lease, $this->expectedRole($lease), $email);
            $this->reset('guarantorEmail');
        } catch (InvitationException $exception) {
            $this->addError('guarantor', $exception->getMessage());
        }
    }

    private function lease(): Lease
    {
        $lease = Lease::query()->findOrFail($this->leaseId);
        Gate::authorize('update', $lease);

        return $lease;
    }

    private function expectedRole(Lease $lease): SignatoryRole
    {
        return is_null($lease->guarantor_id) ? SignatoryRole::Guarantor : SignatoryRole::GuarantorSpouse;
    }

    private function invitation(Lease $lease): ?Invitation
    {
        return Invitation::query()->open()->where('lease_id', $lease->id)->where('role', $this->expectedRole($lease))->latest('id')->first();
    }

    public function render(): View
    {
        $lease = $this->lease();
        $invitation = $this->invitation($lease);
        $maritalStatus = $lease->guarantor_marital_status;
        $regime = $lease->guarantor_property_regime;
        $needsSpouse = ! is_null($maritalStatus) && LeaseRules::needsSpouse($maritalStatus, $regime);

        return view('livewire.landlord.leases.guarantor', [
            'guarantor' => $lease->guarantor()->first()?->only(['name', 'email']),
            'spouse' => $lease->guarantorSpouse()->first()?->only(['name', 'email']),
            'statement' => is_null($maritalStatus) ? null : $maritalStatus->label().(is_null($regime) ? '' : ', '.mb_strtolower($regime->label())),
            'needsSpouse' => $needsSpouse,
            'isSpouseWaived' => $lease->is_spouse_waived,
            'canInvite' => is_null($lease->guarantor_id) || ($needsSpouse && is_null($lease->guarantor_spouse_id)),
            'invitation' => is_null($invitation) ? null : [
                'email' => $invitation->email,
                'status' => $invitation->status()->label(),
                'isPending' => $invitation->status() === InvitationStatus::Pending,
            ],
        ]);
    }
}
