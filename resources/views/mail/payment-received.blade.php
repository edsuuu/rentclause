<x-mail::message>
# Pagamento recebido

@if ($isSimulated)
**Pagamento simulado.** Nenhum dinheiro foi movimentado.

@endif
Recebemos {{ $amount }} em {{ $paidOn }}, referente a {{ $competence }} do imóvel {{ $property }}.

Recibo nº {{ $receiptNumber }}.
@if (! is_null($excess))

Deste valor, {{ $excess }} passam do que era devido. O locador vai devolver a diferença.
@endif

<x-mail::button :url="$url">
Ver o recibo
</x-mail::button>
</x-mail::message>
