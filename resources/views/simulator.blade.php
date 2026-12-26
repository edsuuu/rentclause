<x-layouts.guest title="Simulador de pagamento">
    <div class="simulated"><p>Simulado: nenhum dinheiro é movimentado.</p></div>
    <x-ui.error name="payment" />
    <p>Valor do Pix simulado</p>
    <p class="amount">{{ $amount }}</p>
    @if ($isPaid)
        <p class="stamp stamp-big" aria-hidden="true">Pago</p>
        <p class="paid" role="status">Pagamento simulado concluído.</p>
        <p>Pode fechar esta aba: a outra se atualiza sozinha.</p>
    @elseif ($isActive)
        <form method="POST" action="{{ route('simulator.pay', $providerPaymentId) }}">
            @csrf
            <button class="button button-big" type="submit">Pagar no simulador</button>
        </form>
    @else
        <p>Este Pix venceu ou foi cancelado.</p>
    @endif
</x-layouts.guest>
