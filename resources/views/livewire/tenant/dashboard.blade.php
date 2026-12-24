<div class="grid gap-6">
    @if (is_null($charge))
        <section class="paper">
            <h2>Nada a pagar</h2>
            <p>Você não tem cobrança em aberto.</p>
            <p><a href="{{ route('tenant.receipts') }}">Ver recibos</a></p>
        </section>
    @else
        <section class="paper" @if (is_null($pixCode)) wire:init="openPayment" @endif>
            <h2>{{ $charge['property'] }}</h2>
            <p class="amount" data-testid="total">{{ $charge['total'] }}</p>
            <p>
                Referente a <strong data-testid="competence">{{ $charge['competence'] }}</strong>.
                <span @class(['error' => $charge['isOverdue']])>{{ $charge['isOverdue'] ? 'Venceu' : 'Vence' }} em <strong data-testid="due-on">{{ $charge['due_on'] }}</strong>.</span>
            </p>
            <ul>
                @foreach ($charge['items'] as $item)
                    <li>{{ $item['description'] }}: {{ $item['amount'] }}</li>
                @endforeach
            </ul>

            <x-ui.error name="payment" />

            @if (! is_null($pixCode))
                <div class="grid gap-4" wire:poll.5s>
                    @if ($isSimulated)
                        <p class="simulated">Pagamento simulado: nada é cobrado de verdade.</p>
                    @endif
                    <img class="qr" src="{{ $qrCode }}" alt="QR code do Pix{{ $isSimulated ? ' simulado' : '' }}" width="240" height="240">
                    <div class="field">
                        <label for="pix-code">Pix copia e cola</label>
                        <textarea id="pix-code" rows="4" readonly>{{ $pixCode }}</textarea>
                    </div>
                    <button class="button" type="button" data-copy="pix-code" wire:ignore>Copiar código</button>
                    @if ($isSimulated)
                        <a href="{{ $simulatorUrl }}" target="_blank" rel="noopener">Abrir o simulador de pagamento</a>
                    @endif
                </div>
            @elseif ($isReserved)
                <p role="status" wire:poll.3s="openPayment">Gerando o Pix…</p>
            @else
                <button class="button" type="button" wire:click="openPayment" wire:loading.attr="disabled" wire:cloak>Gerar o Pix</button>
            @endif
        </section>
    @endif

    <section class="paper">
        <h2>Contratos</h2>
        @if (empty($leases))
            <p>Nenhum contrato ainda. Ele aparece aqui quando o locador enviar.</p>
        @else
            <ul class="grid gap-2">
                @foreach ($leases as $lease)
                    <li wire:key="lease-{{ $lease['id'] }}">
                        <a href="{{ route('tenant.leases.show', $lease['id']) }}">{{ $lease['needsSignature'] ? 'Ler e assinar: ' : '' }}{{ $lease['property'] }}</a>
                        <span class="soft">{{ $lease['status'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
