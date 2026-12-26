<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Maintenance;

use App\Domain\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Support\BusinessClock;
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
        $requests = MaintenanceRequest::query()
            ->managedBy($user)
            ->with(['lease.property', 'lease.tenant'])
            ->orderByRaw('case when status = ? then 1 else 0 end', [MaintenanceStatus::Resolved->value])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.landlord.maintenance.index', [
            'requests' => $requests,
            'rows' => $requests->getCollection()->map(fn (MaintenanceRequest $request): array => [
                'id' => $request->id,
                'title' => $request->title,
                'property' => $request->lease?->property?->name,
                'tenant' => $request->lease?->tenant?->name,
                'openedOn' => $request->created_at?->toImmutable()->setTimezone(BusinessClock::TIMEZONE)->format('d/m/Y'),
                'status' => $request->status->label(),
                'isResolved' => $request->status === MaintenanceStatus::Resolved,
            ])->all(),
        ]);
    }
}
