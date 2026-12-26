<div class="stack" wire:poll.5s>
    @if (! $hasProperty)
        <x-ui.empty title="Comece pelo imóvel">
            <p>Cadastre o endereço e as fotos. Depois, monte o contrato e convide o inquilino pelo e-mail dele.</p>
            <a class="button" href="{{ route('landlord.properties.create') }}">Cadastrar o primeiro imóvel</a>
            @if ($isInvited)
                <a class="button button-plain" href="{{ route('tenant.dashboard') }}">Ir para o meu aluguel</a>
            @else
                <p class="soft">Vai alugar de alguém? Peça para o locador convidar você: o link chega por e-mail.</p>
            @endif
        </x-ui.empty>
    @endif

    @if (! empty($charges))
        <section class="tally" aria-label="Valores de {{ $month['label'] }}">
            <div class="tally-main">
                <p>Vence em {{ $month['label'] }}</p>
                <p class="figure">{{ $month['expected'] }}</p>
            </div>
            <div>
                <p>Já entrou</p>
                <p class="figure figure-paid" data-testid="month-paid">{{ $month['paid'] }}</p>
            </div>
            <div>
                <p>Falta entrar</p>
                <p class="figure">{{ $month['open'] }}</p>
            </div>
            <div>
                <p>Em atraso, de qualquer mês</p>
                <p @class(['figure', 'figure-overdue' => $month['hasOverdue']])>{{ $month['overdue'] }}</p>
            </div>
        </section>
    @endif

    @if (! is_null($lease))
        <section class="desk" aria-label="Contrato e meses">
            <article class="sheet sheet-lease">
                @if (! is_null($lease['photoUrl']))
                    <img class="sheet-photo" src="{{ $lease['photoUrl'] }}" alt="Foto de {{ $lease['property'] }}">
                @endif
                <div class="sheet-body">
                    <p class="soft">Contrato de locação residencial</p>
                    <h2 class="sheet-title">{{ $lease['property'] }}</h2>
                    <p>{{ $lease['address'] }}</p>
                    <dl class="facts">
                        <div><dt>Locatário</dt><dd>{{ $lease['tenant'] }}</dd></div>
                        <div><dt>Prazo</dt><dd>{{ $lease['startsOn'] }} a {{ $lease['endsOn'] }}</dd></div>
                        <div><dt>Aluguel</dt><dd>{{ $lease['rent'] }}</dd></div>
                        <div><dt>Vence</dt><dd>Dia {{ $lease['dueDay'] }}. {{ $lease['billingMode'] }}</dd></div>
                        <div><dt>Garantia</dt><dd>{{ $lease['guarantee'] }}</dd></div>
                    </dl>
                    <ul class="signatures" aria-label="Assinaturas">
                        @foreach ($lease['signatures'] as $signature)
                            <li>
                                <span class="signature-name">{{ $signature['name'] }}</span>
                                <span class="soft">{{ $signature['role'] }}, {{ $signature['signed_at'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="sealed"><x-icon.lock /> <span>Texto travado. SHA-256 <span class="hash">{{ $lease['hash'] }}…</span></span></p>
                    <a class="button button-plain" href="{{ route('landlord.leases.show', $lease['id']) }}">Abrir contrato</a>
                </div>
            </article>

            <div class="desk-months">
                <div class="desk-head">
                    <h2>Mês a mês</h2>
                    @if (count($leases) > 1)
                        <div class="field field-inline">
                            <label for="leaseId">Contrato</label>
                            <select id="leaseId" wire:model.live="leaseId" wire:cloak>
                                @foreach ($leases as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
                <x-ui.timeline :years="$lease['years']" />
                <p role="status">
                    @if (is_null($lease['lastPayment']))
                        Nenhum pagamento neste contrato ainda.
                    @else
                        Último pagamento: {{ $lease['lastPayment'] }}.
                    @endif
                </p>
            </div>
        </section>
    @elseif ($hasProperty)
        <x-ui.empty title="Nenhum contrato ativo">
            <p>O contrato e a linha do tempo dos meses aparecem aqui quando as duas partes assinarem.</p>
            <a class="button button-plain" href="{{ route('landlord.leases.index') }}">Ver contratos e convites</a>
        </x-ui.empty>
    @endif

    @if (! empty($tasks))
        <section>
            <h2>Esperando alguém</h2>
            <ul class="tasks">
                @foreach ($tasks as $task)
                    <li wire:key="task-{{ $loop->index }}">
                        <a href="{{ $task['url'] }}">{{ $task['title'] }}</a>
                        <span class="soft">{{ $task['detail'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! empty($charges))
        <section>
            <h2>Cobranças</h2>
            <table class="ledger" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader">Mês de uso</th>
                        <th scope="col" role="columnheader">Imóvel</th>
                        <th scope="col" role="columnheader">Locatário</th>
                        <th scope="col" role="columnheader">Vence em</th>
                        <th scope="col" role="columnheader" class="number">Valor</th>
                        <th scope="col" role="columnheader">Situação</th>
                        <th scope="col" role="columnheader">Recibo</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach ($charges as $charge)
                        <tr role="row" wire:key="charge-{{ $charge['id'] }}" data-testid="charge">
                            <td role="cell" data-label="Mês de uso">{{ $charge['competence'] }}</td>
                            <td role="cell" data-label="Imóvel">{{ $charge['property'] }}</td>
                            <td role="cell" data-label="Locatário">{{ $charge['tenant'] }}</td>
                            <td role="cell" data-label="Vence em">{{ $charge['due_on'] }}</td>
                            <td role="cell" data-label="Valor" class="number">{{ $charge['total'] }}</td>
                            <td role="cell" data-label="Situação"><span @class(['paid' => $charge['isPaid'], 'error' => $charge['isOverdue']]) data-testid="charge-status">
                                @if ($charge['isPaid'])
                                    Paga
                                @elseif ($charge['isCanceled'])
                                    Cancelada
                                @elseif ($charge['isOverdue'])
                                    Em atraso
                                @else
                                    Em aberto
                                @endif
                            </span></td>
                            <td role="cell" data-label="Recibo">
                                @forelse ($charge['receipts'] as $receipt)
                                    <a href="{{ route('receipts.pdf', $receipt['id']) }}">Recibo {{ $receipt['number'] }}</a>
                                @empty
                                    <span class="soft">Sai com o pagamento</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if (count($charges) === $listedCharges)
                <p class="soft">As {{ $listedCharges }} mais recentes. As anteriores estão em cada contrato e nos recibos.</p>
            @endif
        </section>
    @endif
</div>
