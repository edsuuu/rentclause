<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Leases;

use App\Domain\InvitationStatus;
use App\Domain\ManagerPermission;
use App\Domain\Money;
use App\Exceptions\InvitationException;
use App\Models\Invitation;
use App\Models\Lease;
use App\Models\User;
use App\Services\Invitations\InviteTenant;
use App\Support\BusinessClock;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Contratos e convites. O link do convite não passa por aqui: só o estado dele.
 */
final class Index extends Component
{
    use WithPagination;

    public string $notice = '';

    public function resend(int $invitationId, InviteTenant $inviteTenant): void
    {
        $this->reset('notice');

        try {
            $invitation = $inviteTenant->resend($this->invitation($invitationId));
            $this->notice = "Convite reenviado para {$invitation->email}. O link anterior deixou de valer.";
        } catch (InvitationException $exception) {
            $this->addError('invitation', $exception->getMessage());
        }
    }

    public function cancel(int $invitationId, InviteTenant $inviteTenant): void
    {
        $this->reset('notice');

        try {
            $inviteTenant->cancel($this->invitation($invitationId));
            $this->notice = 'Convite cancelado. O link deixou de valer.';
        } catch (InvitationException $exception) {
            $this->addError('invitation', $exception->getMessage());
        }
    }

    private function invitation(int $id): Invitation
    {
        return Invitation::query()->forTenant()->whereIn('landlord_id', $this->user()->landlordIdsFor(ManagerPermission::Leases))->findOrFail($id);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function render(): View
    {
        $leases = Lease::query()
            ->managedBy($this->user(), ManagerPermission::Leases)
            ->with(['property', 'tenant', 'latestVersion', 'terms'])
            ->latest('id')
            ->paginate(20);

        return view('livewire.landlord.leases.index', [
            'invitations' => Invitation::query()->open()->forTenant()->whereIn('landlord_id', $this->user()->landlordIdsFor(ManagerPermission::Leases))->with('property')->latest('id')->get()
                ->map(fn (Invitation $invitation): array => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'property' => $invitation->property?->name,
                    'rent' => Money::format((int) $invitation->terms['rent_cents']),
                    'status' => $invitation->status()->label(),
                    'isPending' => $invitation->status() === InvitationStatus::Pending,
                    'expiresOn' => $invitation->expires_at->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y \à\s H:i'),
                ])->all(),
            'leases' => $leases,
            'rows' => $leases->getCollection()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'tenant' => $lease->tenant?->name,
                'period' => "{$lease->starts_on->format('d/m/Y')} a {$lease->ends_on->format('d/m/Y')}",
                'rent' => Money::format($lease->termOn(BusinessClock::today())->rent_cents ?? $lease->latestVersion?->contract()['rent_cents'] ?? 0),
                'status' => $lease->statusLabel(),
            ])->all(),
        ]);
    }
}
