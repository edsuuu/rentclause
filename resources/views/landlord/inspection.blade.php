<x-layouts.area :title="request()->route('inspection')->kind->label()" area="landlord">
    <x-slot:actions>
        <a href="{{ route('landlord.inspections') }}">Todas as vistorias</a>
    </x-slot:actions>
    <livewire:inspections.show :inspection="request()->route('inspection')" />
</x-layouts.area>
