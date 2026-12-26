<x-layouts.area :title="request()->route('property')->name" area="landlord">
    <x-slot:actions>
        <a class="button button-plain" href="{{ route('landlord.properties.edit', request()->route('property')) }}"><x-icon.pencil /> Editar endereço</a>
        <a class="button" href="{{ route('landlord.leases.create', ['imovel' => request()->route('property')->id]) }}"><x-icon.file-text /> Criar contrato</a>
    </x-slot:actions>
    <livewire:landlord.properties.show :property="request()->route('property')" />
</x-layouts.area>
