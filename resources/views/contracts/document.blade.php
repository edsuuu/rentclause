<div class="contract">
    <p class="notice"><strong>Este é um modelo.</strong> Peça a revisão de um advogado antes de assinar.</p>

    <h2 class="sheet-title">Contrato de locação de imóvel residencial</h2>

    @foreach ($contract['parties'] as $party)
        <p>
            <strong>{{ App\Domain\SignatoryRole::from($party['role'])->label() }}:</strong>
            {{ $party['name'] }}, CPF {{ $party['cpf'] }}, e-mail {{ $party['email'] }}.
        </p>
    @endforeach

    <ol class="clauses">
        @foreach ($contract['clauses'] as $clause)
            <li><strong>{{ $loop->iteration }}. {{ $clause['title'] }}.</strong> {{ $clause['text'] }}</li>
        @endforeach
    </ol>
</div>
