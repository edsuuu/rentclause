<div class="contract">
    <h2 class="sheet-title">Encerramento e acerto final</h2>

    @include('contracts.parties', ['parties' => $term['parties']])

    <p>
        Imóvel: {{ $term['property']['address'] }}. Chaves entregues em {{ Carbon\CarbonImmutable::parse($term['keys_returned_on'])->format('d/m/Y') }}.
        Motivo: {{ mb_strtolower($term['end_reason']) }}.
        @if (! is_null($term['end_basis']))
            O locador se apoia no {{ lcfirst($term['end_basis']) }} (Lei 8.245/1991).
        @endif
    </p>

    <table class="account">
        <caption>O que se paga e o que se devolve</caption>
        <tbody>
            @forelse ($term['items'] as $item)
                <tr>
                    <th scope="row">{{ $item['description'] }}</th>
                    <td class="right">{{ $item['amount_cents'] < 0 ? '− ' : '' }}{{ App\Domain\Money::format(abs($item['amount_cents'])) }}</td>
                </tr>
            @empty
                <tr><th scope="row">Nada em aberto</th><td class="right">{{ App\Domain\Money::format(0) }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th scope="row">
                    @if ($term['balance_cents'] < 0)
                        O locador devolve ao locatário
                    @elseif ($term['balance_cents'] > 0)
                        O locatário paga ao locador
                    @else
                        Contas zeradas
                    @endif
                </th>
                <td class="right" data-testid="balance">{{ App\Domain\Money::format(abs($term['balance_cents'])) }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($term['repairs_note'] !== '')
        <p><strong>Reparos:</strong> {!! nl2br(e($term['repairs_note'])) !!}</p>
    @endif

    <p>Conta feita em {{ Carbon\CarbonImmutable::parse($term['issued_on'])->format('d/m/Y') }}. Multa e juros de cobrança em aberto são os desse dia. Este acerto não gera cobrança no sistema.</p>
</div>
