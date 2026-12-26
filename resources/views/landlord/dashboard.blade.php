<x-layouts.area title="Painel do locador" area="landlord">
    <x-slot:actions>
        <a class="button" href="{{ route('landlord.leases.create') }}"><x-icon.plus /> Novo contrato</a>
    </x-slot:actions>
    <livewire:landlord.dashboard />
</x-layouts.area>
