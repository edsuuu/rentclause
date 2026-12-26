<x-layouts.area title="Histórico" area="tenant">
    <x-ui.empty title="Os meses pagos estão nos recibos">
        <p>A lista com todas as cobranças, mês a mês, vai ficar nesta tela.</p>
        <a class="button button-plain" href="{{ route('tenant.receipts') }}">Ver recibos</a>
    </x-ui.empty>
</x-layouts.area>
