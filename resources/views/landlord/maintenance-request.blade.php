<x-layouts.area :title="request()->route('maintenanceRequest')->title" area="landlord">
    <x-slot:actions>
        <a href="{{ route('landlord.maintenance') }}">Todos os chamados</a>
    </x-slot:actions>
    <livewire:maintenance.show :maintenance-request="request()->route('maintenanceRequest')" />
</x-layouts.area>
