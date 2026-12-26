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
        <section class="due" @if (is_null($pixCode)) wire:init="openPayment" @endif>
            <div @class(['fob', 'fob-overdue' => $charge['isOverdue']])>
                <h2>{{ $charge['property'] }}</h2>
                <p class="amount" data-testid="total">{{ $charge['total'] }}</p>
                <p class="fob-due">{{ $charge['isOverdue'] ? 'Venceu' : 'Vence' }} em <strong data-testid="due-on">{{ $charge['due_on'] }}</strong>, {{ $charge['distance'] }}</p>
                <p>Aluguel de <span data-testid="competence">{{ $charge['competence'] }}</span></p>
            </div>

            <div class="due-pay">
                <x-ui.error name="payment" />

                @if (! is_null($pixCode))
                    <div class="pix" wire:poll.5s>
                        <div wire:ignore>
                            <button class="button button-big" type="button" data-copy="pix-code"><x-icon.copy /> <span data-copy-message>Copiar código Pix</span></button>
                            <span class="sr-only" role="status" data-copy-message></span>
                        </div>
                        @if ($isSimulated)
                            <div class="simulated">
                                <p>Pagamento simulado: nada é cobrado de verdade.</p>
                                <a href="{{ $simulatorUrl }}" target="_blank" rel="noopener">Abrir o simulador de pagamento</a>
                            </div>
                        @endif
                        <div class="pix-other">
                            <img class="qr" src="{{ $qrCode }}" alt="QR code do Pix{{ $isSimulated ? ' simulado' : '' }}" width="240" height="240">
                            <div class="field">
                                <label for="pix-code">Pix copia e cola</label>
                                <textarea id="pix-code" rows="5" readonly>{{ $pixCode }}</textarea>
                                <p class="hint">Com este aparelho, copie o código. Com outro, aponte a câmera do banco para o QR.</p>
                            </div>
                        </div>
                    </div>
                @elseif ($isReserved)
                    <p role="status" wire:poll.3s="openPayment">Gerando o Pix…</p>
                @else
                    <button class="button button-big" type="button" wire:click="openPayment" wire:loading.attr="disabled" wire:cloak>
                        <span wire:loading.remove>Gerar o Pix</span><span wire:loading>Gerando o Pix…</span>
                    </button>
                @endif

                <section>
                    <h3>O que está nesta cobrança</h3>
                    <dl class="bill">
                        @foreach ($charge['items'] as $item)
                            <div><dt>{{ $item['description'] }}</dt><dd>{{ $item['amount'] }}</dd></div>
                        @endforeach
                        <div class="bill-total"><dt>Total</dt><dd>{{ $charge['total'] }}</dd></div>
                    </dl>
                </section>
            </div>
        </section>
    @endif
</div>
