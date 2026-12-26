<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Leases;

use App\Domain\LeaseStatus;
use App\Models\Lease;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    public function render(): View
    {
        $leases = Lease::query()->where('tenant_id', Auth::id())->sent()->with(['property', 'landlord'])->latest('id')->paginate(10);

        return view('livewire.tenant.leases.index', [
            'leases' => $leases,
            'rows' => $leases->getCollection()->map(fn (Lease $lease): array => [
                'id' => $lease->id,
                'property' => $lease->property?->name,
                'landlord' => $lease->landlord?->name,
                'period' => "{$lease->starts_on->format('d/m/Y')} a {$lease->ends_on->format('d/m/Y')}",
                'status' => $lease->status->label(),
                'needsSignature' => $lease->status === LeaseStatus::AwaitingSignature,
            ])->all(),
        ]);
    }
}
