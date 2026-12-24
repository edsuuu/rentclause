<div class="grid gap-6" wire:poll.5s>
    <section class="paper">
        <h2>Cobranças</h2>
        @if (empty($charges))
            <p>Nenhuma cobrança ainda. A primeira nasce quando o contrato fica ativo.</p>
        @else
            <div class="scroll-x">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Mês de uso</th>
                            <th scope="col">Imóvel</th>
                            <th scope="col">Locatário</th>
                            <th scope="col">Vence em</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Situação</th>
                            <th scope="col">Recibo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($charges as $charge)
                            <tr wire:key="charge-{{ $charge['id'] }}" data-testid="charge">
                                <td>{{ $charge['competence'] }}</td>
                                <td>{{ $charge['property'] }}</td>
                                <td>{{ $charge['tenant'] }}</td>
                                <td>{{ $charge['due_on'] }}</td>
                                <td>{{ $charge['total'] }}</td>
                                <td @class(['paid' => $charge['isPaid'], 'error' => $charge['isOverdue']]) data-testid="charge-status">
                                    @if ($charge['isPaid'])
                                        Paga
                                    @elseif ($charge['isCanceled'])
                                        Cancelada
                                    @elseif ($charge['isOverdue'])
                                        Em atraso
                                    @else
                                        Em aberto
                                    @endif
                                </td>
                                <td>
                                    @foreach ($charge['receipts'] as $receipt)
                                        <a href="{{ route('receipts.pdf', $receipt['id']) }}">Recibo {{ $receipt['number'] }}</a>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="paper">
        <h2>Contratos</h2>
        @if (empty($leases))
            <p>Nenhum contrato ainda.</p>
            @if ($hasProperty)
                <a class="button" href="{{ route('landlord.leases.create') }}">Criar contrato</a>
            @else
                <p>Para criar um contrato, é preciso ter um imóvel cadastrado.</p>
            @endif
        @else
            <ul class="grid gap-2">
                @foreach ($leases as $lease)
                    <li wire:key="lease-{{ $lease['id'] }}">
                        <a href="{{ route('landlord.leases.show', $lease['id']) }}">{{ $lease['property'] }}, com {{ $lease['tenant'] }}</a>
                        <span class="soft">{{ $lease['status'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
