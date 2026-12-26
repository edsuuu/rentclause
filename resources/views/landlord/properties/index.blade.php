<x-layouts.area title="Imóveis" area="landlord">
    <x-slot:actions>
        <a class="button" href="{{ route('landlord.properties.create') }}"><x-icon.plus /> Cadastrar imóvel</a>
    </x-slot:actions>
    <livewire:landlord.properties.index />
</x-layouts.area>
