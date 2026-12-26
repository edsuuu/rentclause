<div class="contract">
    <h2 class="sheet-title">Termo de reajuste do aluguel</h2>

    @include('contracts.parties', ['parties' => array_slice($term['contract']['parties'], 0, 2)])

    <p>
        Imóvel: {{ $term['contract']['property']['address'] }}. Contrato que começou em {{ Carbon\CarbonImmutable::parse($term['contract']['starts_on'])->format('d/m/Y') }},
        com o conteúdo de SHA-256 <span class="hash">{{ $term['contentSha256'] }}</span>.
    </p>

    <p>
        Pela cláusula de reajuste do contrato, o aluguel passa de {{ $term['previousRent'] }} para <strong>{{ $term['rent'] }}</strong> por mês a partir de {{ $term['startsOn'] }}.
        A variação acumulada do {{ $term['index'] }} em 12 meses, informada pelo locador, é de {{ $term['percent'] }}.
    </p>

    <p>Reajuste com intervalo de 12 meses ou mais (Lei 10.192/2001, art. 2º, § 1º). Cobrança já gerada não muda. Os outros valores e as outras cláusulas continuam iguais.</p>

    <p>Registrado por {{ $term['author'] }} em {{ $term['issuedAt'] }} (Brasília).</p>
</div>
