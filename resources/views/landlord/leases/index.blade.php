<x-layouts.area title="Contratos" area="landlord">
    <x-slot:actions>
        <a class="button" href="{{ route('landlord.leases.create') }}"><x-icon.plus /> Novo contrato</a>
    </x-slot:actions>
    <livewire:landlord.leases.index />
</x-layouts.area>
