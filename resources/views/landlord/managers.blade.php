<x-layouts.area title="Administradores" area="landlord">
    <x-ui.empty title="Só você cuida dos imóveis">
        <p>Chamar alguém para ajudar, com permissão limitada, vai ficar nesta tela.</p>
        <a class="button button-plain" href="{{ route('landlord.properties.index') }}">Ver imóveis</a>
    </x-ui.empty>
</x-layouts.area>
