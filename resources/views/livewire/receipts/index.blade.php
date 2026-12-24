<section class="paper">
    @if (empty($rows))
        <p>Nenhum recibo ainda. Ele sai sozinho quando o pagamento entra.</p>
    @else
        <ul class="grid gap-3">
            @foreach ($rows as $row)
                <li wire:key="receipt-{{ $row['id'] }}">
                    <a href="{{ route('receipts.pdf', $row['id']) }}">Recibo {{ $row['number'] }}, {{ $row['competence'] }}</a>
                    <span class="soft">{{ $row['property'] }}, {{ $row['amount'] }}, emitido em {{ $row['issued_at'] }}</span>
                </li>
            @endforeach
        </ul>
        {{ $receipts->links('components.ui.pagination') }}
    @endif
</section>
