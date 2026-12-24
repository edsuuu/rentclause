<?php

declare(strict_types=1);

namespace App\Livewire\Landlord;

use App\Domain\ChargeStatus;
use App\Domain\Money;
use App\Models\Charge;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Dashboard extends Component
{
    private const int LISTED_CHARGES = 50;

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();

        return view('livewire.landlord.dashboard', [
            'hasProperty' => $user->properties()->exists(),
            'leases' => $user->landlordLeases()->with(['property', 'tenant'])->latest('id')->get()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'tenant' => $lease->tenant?->name,
                'status' => $lease->status->label(),
            ])->all(),
            'charges' => $this->charges($user),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function charges(User $user): array
    {
        return Charge::query()
            ->whereHas('lease', fn ($leases) => $leases->where('landlord_id', $user->id))
            ->with(['lease.property', 'lease.tenant', 'payments.receipt'])
            ->orderByDesc('competence')
            ->orderByDesc('id')
            ->limit(self::LISTED_CHARGES)
            ->get()
            ->map(fn (Charge $charge): array => [
                'id' => $charge->id,
                'property' => $charge->lease?->property?->name,
                'tenant' => $charge->lease?->tenant?->name,
                'competence' => $charge->competenceLabel(),
                'due_on' => $charge->due_on->format('d/m/Y'),
                'total' => Money::format($charge->total_cents),
                'isPaid' => $charge->status === ChargeStatus::Paid,
                'isCanceled' => $charge->status === ChargeStatus::Canceled,
                'isOverdue' => $charge->isOverdue(),
                'receipts' => $charge->payments->pluck('receipt')->filter()->map->only(['id', 'number'])->values()->all(),
            ])->all();
    }
}
