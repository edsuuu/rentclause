<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhum recibo ainda">
            <p>Ele sai sozinho quando o pagamento entra.</p>
        </x-ui.empty>
    @else
        <ul class="slips">
            @foreach ($rows as $row)
                <li class="slip" wire:key="receipt-{{ $row['id'] }}">
                    <a href="{{ route('receipts.pdf', $row['id']) }}">Recibo {{ $row['number'] }}, {{ $row['competence'] }}</a>
                    <span class="slip-amount">{{ $row['amount'] }}</span>
                    <span class="soft">{{ $row['property'] }}, emitido em {{ $row['issued_at'] }}{{ is_null($row['refunded']) ? '' : ', com '.$row['refunded'].' devolvidos' }}</span>
                </li>
            @endforeach
        </ul>
        {{ $receipts->links('components.ui.pagination') }}
    @endif
</div>
