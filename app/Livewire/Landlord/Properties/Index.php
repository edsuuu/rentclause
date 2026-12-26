<?php

declare(strict_types=1);

namespace App\Livewire\Landlord\Properties;

use App\Models\Property;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use WithPagination;

    public function render(): View
    {
        $properties = Property::query()
            ->where('landlord_id', Auth::id())
            ->with(['cover', 'activeLease.tenant'])
            ->withCount('photos')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20);

        return view('livewire.landlord.properties.index', [
            'properties' => $properties,
            'rows' => $properties->getCollection()->map(fn (Property $property): array => [
                'id' => $property->id,
                'name' => $property->name,
                'address' => $property->address(),
                'photoUrl' => is_null($property->cover) ? null : route('landlord.properties.photo', [$property->id, $property->cover->id]),
                'photos' => (int) $property->getAttribute('photos_count'),
                'tenant' => $property->activeLease?->tenant?->name,
                'endsOn' => $property->activeLease?->ends_on->format('d/m/Y'),
            ])->all(),
        ]);
    }
}
