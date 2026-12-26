<div>
    @if (! $hasIndex)
        <x-ui.empty title="Este contrato não tem índice de reajuste">
            <p>Sem índice no contrato, o aluguel só muda por acordo, em aditivo assinado pelas partes.</p>
            <a class="button" href="{{ route('landlord.leases.addendum', $leaseId) }}">Fazer aditivo</a>
        </x-ui.empty>
    @else
        <form class="form" wire:submit="save" wire:cloak>
            <fieldset>
                <legend>{{ $property }}</legend>
                <p class="hint">Consulte a variação acumulada do {{ $index }} nos últimos 12 meses. O sistema não busca o índice: quem informa é você.</p>
                <div class="fields">
                    <dl class="facts field-wide">
                        <div><dt>Hoje</dt><dd>{{ $currentRent }} por mês</dd></div>
                        <div><dt>Desde</dt><dd>{{ $rentChangedOn }}</dd></div>
                        <div><dt>Pode mudar</dt><dd>A partir de {{ $allowedFrom }}</dd></div>
                    </dl>
                    <x-ui.field name="percent" label="Variação do {{ $index }} em 12 meses (%)" wire:model.live.blur="percent" inputmode="decimal" placeholder="4,83" autocomplete="off" hint="Índice negativo leva o sinal de menos." required />
                    <x-ui.field name="adjustsOn" label="Vale a partir de" type="date" wire:model.live.blur="adjustsOn" hint="Cobrança já gerada não muda." required />
                    <div class="field-wide" role="status">
                        @if (! is_null($preview['refusal']))
                            <p class="notice notice-bad">{{ $preview['refusal'] }}</p>
                        @elseif (! is_null($preview['rent']))
                            <p>O aluguel passa a</p>
                            <p class="figure" data-testid="new-rent">{{ $preview['rent'] }}</p>
                        @endif
                    </div>
                </div>
            </fieldset>
            <div class="form-end">
                <x-ui.error name="adjustment" />
                <button class="button" type="submit" wire:loading.attr="disabled">Gravar reajuste</button>
                <p class="hint">Sai um termo em PDF, e o locatário é avisado por e-mail.</p>
            </div>
        </form>
    @endif
</div>
