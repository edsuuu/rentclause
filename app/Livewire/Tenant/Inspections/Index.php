<?php

declare(strict_types=1);

namespace App\Livewire\Tenant\Inspections;

use App\Models\Inspection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class Index extends Component
{
    public function render(): View
    {
        return view('livewire.tenant.inspections.index', [
            'rows' => Inspection::query()
                ->whereRelation('lease', 'tenant_id', Auth::id())
                ->with('lease.property')
                ->latest('id')
                ->get()
                ->map(fn (Inspection $inspection): array => [
                    'id' => $inspection->id,
                    'label' => $inspection->kind->label(),
                    'property' => $inspection->lease?->property?->name,
                    'status' => $inspection->statusLabel(),
                    'needsMe' => ! $inspection->isLocked() && is_null($inspection->tenant_accepted_at),
                ])->all(),
        ]);
    }
}
