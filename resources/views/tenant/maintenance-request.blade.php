<x-layouts.area :title="request()->route('maintenanceRequest')->title" area="tenant">
    <x-slot:actions>
        <a href="{{ route('tenant.maintenance') }}">Todos os chamados</a>
    </x-slot:actions>
    <livewire:maintenance.show :maintenance-request="request()->route('maintenanceRequest')" />
</x-layouts.area>
