<div class="stack">
    @foreach ($toSign as $version)
        <section class="call" wire:key="sign-{{ $loop->index }}">
            <p><strong>{{ $version['landlord'] }}</strong> enviou {{ $version['document'] }} para você ler e assinar.</p>
            <a class="button" href="{{ $version['url'] }}"><x-icon.file-text /> <span>Ler e assinar: {{ $version['property'] }}</span></a>
        </section>
    @endforeach
    @foreach ($toSettle as $settlement)
        <section class="call" wire:key="settle-{{ $loop->index }}">
            <p>O acerto final de <strong>{{ $settlement['property'] }}</strong> espera a sua resposta.</p>
            <a class="button" href="{{ $settlement['url'] }}"><x-icon.wallet /> Conferir o acerto</a>
        </section>
    @endforeach

    @if (is_null($charge))
        @if (is_null($lastPaid))
            <x-ui.empty title="Nada a pagar">
                <p>Você não tem cobrança em aberto.</p>
                @forelse ($beingPrepared as $lease)
                    <p>{{ $lease['landlord'] }} está preparando o contrato de {{ $lease['property'] }}. Ele aparece aqui para você ler antes de assinar.</p>
                @empty
                    <p class="soft">A cobrança aparece aqui quando o contrato estiver assinado pelas duas partes.</p>
                @endforelse
            </x-ui.empty>
        @else
            <section class="due due-settled">
                <div class="fob">
                    <h2>Nada a pagar</h2>
                    <p class="amount">{{ $lastPaid['total'] }}</p>
                    <p class="stamp stamp-big">Pago</p>
                    <p>{{ $lastPaid['competence'] }}, pago em {{ $lastPaid['paid_on'] }}</p>
                </div>
                <div class="due-pay">
                    <p>Você não tem cobrança em aberto. A próxima aparece aqui no começo do mês.</p>
                    <a class="button button-plain" href="{{ route('tenant.receipts') }}"><x-icon.receipt /> Ver o recibo</a>
                    <x-ui.timeline :years="$lastPaid['years']" />
                </div>
            </section>
        @endif
    @else
        <section class="due" @if (is_null($charge['payment']['pixCode'])) wire:init="openPayment" @endif>
            <div @class(['fob', 'fob-overdue' => $charge['isOverdue']])>
                <h2>{{ $charge['property'] }}</h2>
                <p class="amount" data-testid="total">{{ $charge['bill']['total'] }}</p>
                <p class="fob-due">{{ $charge['isOverdue'] ? 'Venceu' : 'Vence' }} em <strong data-testid="due-on">{{ $charge['due_on'] }}</strong>, {{ $charge['distance'] }}</p>
                <p>Aluguel de <span data-testid="competence">{{ $charge['competence'] }}</span></p>
            </div>

            <div class="due-pay">
                <x-billing.pay :payment="$charge['payment']" />

                <section>
                    <h3>O que está nesta cobrança</h3>
                    <x-billing.bill :bill="$charge['bill']" />
                </section>
            </div>
        </section>
    @endif
</div>
