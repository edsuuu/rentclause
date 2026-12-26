<div class="stack">
    @if (empty($leases))
        <x-ui.empty title="Nenhum contrato ativo">
            <p>O aviso de saída fica aqui enquanto você tem um contrato ativo.</p>
            <a class="button button-plain" href="{{ route('tenant.leases.index') }}">Ver contratos</a>
        </x-ui.empty>
    @else
        <x-ui.error name="exit" />
        @if (count($leases) > 1)
            <div class="field" wire:cloak>
                <label for="leaseId">Contrato</label>
                <select id="leaseId" wire:model.live="leaseId">
                    @foreach ($leases as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if (! is_null($sent))
            <section class="due">
                <div class="fob" data-testid="exit-sent">
                    <h2>{{ $property }}</h2>
                    <p>Você avisou que sai em</p>
                    <p class="amount">{{ $sent['leavesOn'] }}</p>
                    <p>Aviso feito em {{ $sent['requestedOn'] }}</p>
                </div>
                <div class="due-pay">
                    <dl class="bill">
                        <div class="bill-total"><dt>Custo da saída nesse dia</dt><dd>{{ $sent['total'] }}</dd></div>
                    </dl>
                    <p>O locador foi avisado. O contrato e as cobranças continuam até você entregar as chaves; a conta final leva em conta o dia da entrega.</p>
                    <button class="button button-plain" type="button" wire:click="withdraw" wire:confirm="Retirar o aviso de saída?" wire:loading.attr="disabled" wire:cloak>Retirar o aviso</button>
                </div>
            </section>
        @else
            <form class="due" wire:submit="save" wire:cloak>
                <div class="fob" data-testid="exit-quote" role="status">
                    <h2>{{ $property }}</h2>
                    @if (is_null($quote))
                        <p>Escolha um dia de hoje até daqui a um ano para ver quanto custa sair.</p>
                    @else
                        <p>Sair em {{ $quote['leavesOn'] }} custa</p>
                        <p class="amount">{{ $quote['total'] }}</p>
                        <p>{{ $isIndefinite ? "O prazo acabou em {$endsOn}" : "O prazo vai até {$endsOn}" }}</p>
                    @endif
                </div>

                <div class="due-pay">
                    <x-ui.field name="leavesOn" label="Dia em que você entrega as chaves" type="date" :min="$today" wire:model.live.blur="leavesOn" required />
                    <label class="check">
                        <input type="checkbox" wire:model.live="isJobTransfer">
                        <span>Meu empregador me transferiu para outra cidade</span>
                    </label>

                    @if (! is_null($quote))
                        <section>
                            <h3>De onde vem o valor</h3>
                            <dl class="bill">
                                <div><dt>Multa proporcional ao tempo que falta</dt><dd>{{ $quote['fine'] }}</dd></div>
                                <div><dt>Falta do aviso de 30 dias</dt><dd>{{ $quote['missingNotice'] }}</dd></div>
                                <div class="bill-total"><dt>Total</dt><dd>{{ $quote['total'] }}</dd></div>
                            </dl>
                        </section>
                        @if ($quote['isWaived'])
                            <p class="notice">Transferência pelo empregador, avisada 30 dias antes, dispensa a multa (Lei 8.245/1991, art. 4º, parágrafo único). O locador pode pedir o documento do empregador.</p>
                        @elseif ($quote['hasFine'])
                            <p class="soft">A multa inteira do contrato é {{ $quote['fullFine'] }}. Ela diminui na proporção do tempo já cumprido (Lei 8.245/1991, art. 4º). Se a transferência for do seu empregador, avise 30 dias antes para não pagar.</p>
                        @elseif ($quote['hasMissingNotice'])
                            <p class="soft">Em prazo indeterminado, sair com menos de 30 dias de aviso custa um mês de aluguel e encargos (Lei 8.245/1991, art. 6º). Com 30 dias, não custa nada.</p>
                        @else
                            <p class="soft">Nesse dia, sair não tem multa.</p>
                        @endif
                    @endif

                    <button class="button button-big" type="submit" wire:loading.attr="disabled">Avisar o locador que vou sair</button>
                    <p class="hint">É o seu aviso por escrito, com a data de hoje. As cobranças param na entrega das chaves.</p>
                </div>
            </form>
        @endif
    @endif
</div>
