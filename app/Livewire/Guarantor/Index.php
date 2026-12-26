<?php

declare(strict_types=1);

namespace App\Livewire\Guarantor;

use App\Domain\LeaseStatus;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $leases = Lease::query()->guaranteedBy($user)->with(['property', 'landlord', 'tenant'])->latest('id')->paginate(10);

        return view('livewire.guarantor.index', [
            'leases' => $leases,
            'rows' => $leases->getCollection()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'landlord' => $lease->landlord?->name,
                'tenant' => $lease->tenant?->name,
                'role' => $lease->guarantor_id === $user->id ? 'Fiador' : 'Cônjuge do fiador',
                'status' => $lease->statusLabel(),
                'action' => match ($lease->status) {
                    LeaseStatus::Draft => $lease->guarantor_id === $user->id ? 'Declarar estado civil' : 'Ver a fiança',
                    LeaseStatus::AwaitingSignature => 'Ler e assinar',
                    default => 'Abrir contrato',
                },
            ])->all(),
        ]);
    }
}
