@props(['payment'])
<x-ui.error name="payment" />

@if (! is_null($payment['pixCode']))
    <div class="pix" wire:poll.5s>
        @if (! is_null($payment['partialAmount']))
            <p class="notice">Este código cobra <strong>{{ $payment['partialAmount'] }}</strong>, a parte combinada com o locador. O que faltar continua em aberto.</p>
        @endif
        <div wire:ignore>
            <button class="button button-big" type="button" data-copy="pix-code"><x-icon.copy /> <span data-copy-message>Copiar código Pix</span></button>
            <span class="sr-only" role="status" data-copy-message></span>
        </div>
        @if ($payment['isSimulated'])
            <div class="simulated">
                <p>Pagamento simulado: nada é cobrado de verdade.</p>
                <a href="{{ $payment['simulatorUrl'] }}" target="_blank" rel="noopener">Abrir o simulador de pagamento</a>
            </div>
        @endif
        <div class="pix-other">
            <img class="qr" src="{{ $payment['qrCode'] }}" alt="QR code do Pix{{ $payment['isSimulated'] ? ' simulado' : '' }}" width="240" height="240">
            <div class="field">
                <label for="pix-code">Pix copia e cola</label>
                <textarea id="pix-code" rows="5" readonly>{{ $payment['pixCode'] }}</textarea>
                <p class="hint">Com este aparelho, copie o código. Com outro, aponte a câmera do banco para o QR. Vale até {{ $payment['expiresOn'] }}.</p>
            </div>
        </div>
        @if (! is_null($payment['digitableLine']))
            <div class="stack-tight">
                <div class="field">
                    <label for="digitable-line">Linha digitável do boleto{{ $payment['isSimulated'] ? ' simulado' : '' }}</label>
                    <textarea id="digitable-line" rows="2" readonly>{{ $payment['digitableLine'] }}</textarea>
                    <p class="hint">O boleto e o Pix cobram a mesma conta: pague por um só.</p>
                </div>
                <div wire:ignore>
                    <button class="button button-plain" type="button" data-copy="digitable-line"><x-icon.copy /> <span data-copy-message>Copiar linha do boleto</span></button>
                    <span class="sr-only" role="status" data-copy-message></span>
                </div>
            </div>
        @endif
    </div>
@elseif ($payment['isReserved'])
    <p role="status" wire:poll.3s="openPayment">Gerando o Pix e o boleto…</p>
@else
    @if (! is_null($payment['previous']))
        <p class="notice">{{ $payment['previous'] }}</p>
    @endif
    <button class="button button-big" type="button" wire:click="openPayment" wire:loading.attr="disabled" wire:cloak>
        <span wire:loading.remove>Gerar o Pix e o boleto</span><span wire:loading>Gerando o Pix e o boleto…</span>
    </button>
@endif
