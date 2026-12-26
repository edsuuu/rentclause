<div class="contract">
    <p class="notice"><strong>Este é um modelo.</strong> Peça a revisão de um advogado antes de assinar.</p>

    <h2 class="sheet-title">Aditivo ao contrato de locação residencial</h2>

    @include('contracts.parties', ['parties' => $contract['parties']])

    <p>
        Imóvel: {{ $contract['property']['address'] }}. Contrato que começou em {{ Carbon\CarbonImmutable::parse($contract['original']['starts_on'])->format('d/m/Y') }},
        com o conteúdo de SHA-256 <span class="hash">{{ $contract['original']['content_sha256'] }}</span>, que continua como foi assinado.
    </p>

    <ol class="clauses">
        @foreach ($contract['clauses'] as $clause)
            <li><strong>{{ $loop->iteration }}. {{ $clause['title'] }}.</strong> {!! nl2br(e($clause['text'])) !!}</li>
        @endforeach
    </ol>
</div>
