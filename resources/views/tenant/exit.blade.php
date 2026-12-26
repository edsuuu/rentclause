<x-layouts.area title="Pedido de saída" area="tenant">
    <x-ui.empty title="Nenhum pedido de saída">
        <p>Avisar que vai sair e ver a multa antes de confirmar vai ficar nesta tela. Por enquanto, fale direto com o locador.</p>
        <a class="button button-plain" href="{{ route('tenant.leases.index') }}">Ver o contrato</a>
    </x-ui.empty>
</x-layouts.area>
