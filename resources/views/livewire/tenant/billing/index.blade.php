<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhuma cobrança ainda">
            <p>Cada mês do aluguel aparece aqui, pago ou não, a partir do contrato assinado.</p>
        </x-ui.empty>
    @else
        <ul class="slips">
            @foreach ($rows as $row)
                <li class="slip" wire:key="charge-{{ $row['id'] }}" data-testid="charge">
                    <a href="{{ route('tenant.charges.show', $row['id']) }}">{{ $row['competence'] }}</a>
                    <span class="slip-amount">{{ $row['amount'] }}</span>
                    <span class="soft"><strong @class(['paid' => $row['isPaid'], 'error' => $row['isOverdue']])>{{ $row['status'] }}</strong>, vencimento {{ $row['dueOn'] }}, {{ $row['property'] }}</span>
                </li>
            @endforeach
        </ul>
        {{ $charges->links('components.ui.pagination') }}
    @endif
</div>
