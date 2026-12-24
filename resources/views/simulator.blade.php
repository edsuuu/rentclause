<x-layouts.guest title="Simulador de pagamento">
    <p class="simulated">Simulado: nenhum dinheiro é movimentado.</p>
    <x-ui.error name="payment" />
    <section class="paper">
        <p>Valor do Pix simulado</p>
        <p class="amount">{{ $amount }}</p>
        @if ($isPaid)
            <p class="paid" role="status">Pagamento simulado concluído.</p>
        @elseif ($isActive)
            <form method="POST" action="{{ route('simulator.pay', $providerPaymentId) }}">
                @csrf
                <button class="button" type="submit">Pagar no simulador</button>
            </form>
        @else
            <p>Este Pix venceu ou foi cancelado.</p>
        @endif
    </section>
</x-layouts.guest>
