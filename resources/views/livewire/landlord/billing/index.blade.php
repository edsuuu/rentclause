<div class="stack">
    @if (! $hasAnyCharge)
        <x-ui.empty title="Nenhuma cobrança ainda">
            <p>A cobrança de cada mês nasce sozinha quando o contrato fica ativo.</p>
            <a class="button button-plain" href="{{ route('landlord.leases.index') }}">Ver contratos</a>
        </x-ui.empty>
    @else
        <x-billing.month :month="$month" />

        <section class="stack-tight">
            <div class="desk-head">
                <h2>Quem pagou e quem deve</h2>
                <div class="field field-inline">
                    <label for="filter">Situação</label>
                    <select id="filter" wire:model.live="filter" wire:cloak>
                        @foreach ($filters as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if (empty($rows))
                <p class="notice" role="status">Nenhuma cobrança nesta situação.</p>
            @else
                <table class="ledger" role="table">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader">Mês de uso</th>
                            <th scope="col" role="columnheader">Locatário</th>
                            <th scope="col" role="columnheader">Imóvel</th>
                            <th scope="col" role="columnheader">Vence em</th>
                            <th scope="col" role="columnheader" class="number">Valor</th>
                            <th scope="col" role="columnheader">Situação</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach ($rows as $row)
                            <tr role="row" wire:key="charge-{{ $row['id'] }}" data-testid="charge">
                                <td role="cell" data-label="Mês de uso"><a href="{{ route('landlord.charges.show', $row['id']) }}">{{ $row['competence'] }}<span class="sr-only">, {{ $row['tenant'] }}</span></a></td>
                                <td role="cell" data-label="Locatário">{{ $row['tenant'] }}</td>
                                <td role="cell" data-label="Imóvel">{{ $row['property'] }}</td>
                                <td role="cell" data-label="Vence em">{{ $row['dueOn'] }}</td>
                                <td role="cell" data-label="Valor" class="number">{{ $row['amount'] }}</td>
                                <td role="cell" data-label="Situação">
                                    <span @class(['paid' => $row['isPaid'], 'error' => $row['isOverdue']]) data-testid="charge-status">{{ $row['status'] }}{{ $row['isPartial'] ? ', parte paga' : '' }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="hint">O valor em aberto já traz a multa e os juros até hoje, e desconta o que entrou.</p>
                {{ $charges->links('components.ui.pagination') }}
            @endif
        </section>
    @endif
</div>
