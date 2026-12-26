<div class="split">
    <div class="stack">
        <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>

        <section class="sheet sheet-body">
            <h2>A conta deste mês</h2>
            <x-billing.bill :bill="$bill" />
            <p class="hint">O contrato prevê {{ $lateFees }} por atraso.</p>
        </section>

        <section class="stack-tight">
            <h2>O que já entrou</h2>
            @forelse ($payments as $payment)
                <article class="sheet sheet-body" wire:key="payment-{{ $payment['id'] }}" data-testid="payment">
                    <div class="desk-head">
                        <h3>{{ $payment['amount'] }} em {{ $payment['paidOn'] }}</h3>
                        @if (! is_null($payment['receipt']))
                            <a href="{{ route('receipts.pdf', $payment['receipt']['id']) }}">Recibo {{ $payment['receipt']['number'] }}</a>
                        @endif
                    </div>
                    <p>{{ $payment['method'] }}{{ is_null($payment['reason']) ? '' : ': '.$payment['reason'] }}</p>
                    <dl class="bill">
                        @foreach ($payment['parts'] as $description => $amount)
                            <div><dt>{{ $description }}</dt><dd>{{ $amount }}</dd></div>
                        @endforeach
                        @foreach ($payment['refunds'] as $refund)
                            <div wire:key="refund-{{ $refund['id'] }}" data-testid="refund"><dt>{{ $refund['status'] }}: {{ $refund['reason'] }}</dt><dd>-{{ $refund['amount'] }}</dd></div>
                        @endforeach
                    </dl>
                    @if (! is_null($payment['excess']))
                        <p class="notice">O locatário pagou <strong>{{ $payment['excess'] }}</strong> a mais. Devolva por fora e registre aqui.</p>
                    @endif

                    @if ($canManage && $refundingId === $payment['id'])
                        <form class="stack-tight" wire:submit="refund">
                            <div class="fields">
                                <x-ui.field name="refundAmount" label="Quanto volta" inputmode="decimal" wire:model="refundAmount" required />
                                <x-ui.field name="refundMethod" label="Como volta" wire:model="refundMethod" hint="Baixa manual só se devolve por fora." required>
                                    <option value="provider">Estorno pelo Pix ou boleto pago</option>
                                    <option value="manual">Já devolvi por fora</option>
                                </x-ui.field>
                                <x-ui.field name="refundReason" label="Motivo da devolução" maxlength="255" wire:model="refundReason" required />
                            </div>
                            <div class="actions">
                                <button class="button" type="submit" wire:loading.attr="disabled" wire:target="refund">Registrar devolução</button>
                                <button class="button button-plain" type="button" wire:click="closeRefund">Desistir</button>
                            </div>
                        </form>
                    @elseif ($canManage && $payment['canRefund'])
                        <div wire:cloak>
                            <button class="button button-plain" type="button" wire:click="startRefund({{ $payment['id'] }})" wire:loading.attr="disabled">
                                {{ is_null($payment['excess']) ? 'Estornar ou devolver' : 'Registrar devolução do excedente' }}
                            </button>
                        </div>
                    @endif
                </article>
            @empty
                <p>Nada ainda. O recibo sai sozinho quando o pagamento entra.</p>
            @endforelse
        </section>
    </div>

    <aside class="stack side">
        <p class="lease-status" data-testid="charge-status"><span @class(['paid' => $isPaid, 'error' => $isOverdue])>{{ $status }}</span></p>
        <dl class="facts">
            <div><dt>Locatário</dt><dd>{{ $tenant }}</dd></div>
            <div><dt>Imóvel</dt><dd>{{ $property }}</dd></div>
            <div><dt>Vence em</dt><dd>{{ $dueOn }}</dd></div>
            @if (! is_null($canceledBecause))
                <div><dt>Motivo</dt><dd>{{ $canceledBecause }}</dd></div>
            @endif
        </dl>

        @if ($canReceive)
            <details class="fold" wire:ignore.self>
                <summary>Dar baixa manual</summary>
                <form class="stack-tight" wire:submit="recordPayment" wire:cloak>
                    <p>Para dinheiro que entrou por fora. O Pix e o boleto em aberto são cancelados.</p>
                    <x-ui.field name="amount" label="Quanto entrou" inputmode="decimal" wire:model="amount" hint="Menos que o total vira pagamento em parte." required />
                    <x-ui.field name="paidOn" label="Dia em que entrou" type="date" :max="$today" wire:model="paidOn" hint="Multa e juros contam até este dia." required />
                    <x-ui.field name="paymentReason" label="Motivo da baixa" maxlength="255" wire:model="paymentReason" hint="Por exemplo: pago em dinheiro." required />
                    <button class="button" type="submit" wire:loading.attr="disabled" wire:target="recordPayment">
                        <span wire:loading.remove wire:target="recordPayment">Registrar baixa</span><span wire:loading wire:target="recordPayment">Registrando…</span>
                    </button>
                </form>
            </details>
            <details class="fold" wire:ignore.self>
                <summary>Cobrar só uma parte</summary>
                <form class="stack-tight" wire:submit="requestPartial" wire:cloak>
                    <p>O locatário passa a ver um Pix deste valor no lugar do atual. O que faltar continua em aberto.</p>
                    <x-ui.field name="partialAmount" label="Valor da parte" inputmode="decimal" wire:model="partialAmount" required />
                    <button class="button" type="submit" wire:loading.attr="disabled" wire:target="requestPartial">Emitir código da parte</button>
                </form>
            </details>
        @endif
        @if ($canCancel)
            <details class="fold" wire:ignore.self>
                <summary>Cancelar esta cobrança</summary>
                <form class="stack-tight" wire:submit="cancel" wire:confirm="Cancelar esta cobrança? Isso não se desfaz." wire:cloak>
                    <x-ui.field name="cancelReason" label="Motivo do cancelamento" maxlength="255" wire:model="cancelReason" required />
                    <button class="button" type="submit" wire:loading.attr="disabled" wire:target="cancel">Cancelar cobrança</button>
                </form>
            </details>
        @endif

        @if (! empty($requests))
            <section>
                <h2>Pix e boletos emitidos</h2>
                <ul class="tasks">
                    @foreach ($requests as $paymentRequest)
                        <li wire:key="request-{{ $paymentRequest['id'] }}"><span>{{ $paymentRequest['title'] }}</span> <span class="soft">{{ $paymentRequest['detail'] }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </aside>
</div>
