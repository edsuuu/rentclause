<form class="form" wire:submit="save" wire:cloak>
    <p>{{ $property }}, com {{ $tenant }}. O contrato assinado não muda: o aditivo é outro documento, que as mesmas pessoas assinam. Preencha só o que muda.</p>
    <fieldset>
        <legend>Prazo</legend>
        <p class="hint">Hoje o prazo {{ $isIndefinite ? 'acabou em' : 'vai até' }} {{ $endsOn }}{{ $isIndefinite ? ', e o contrato segue por prazo indeterminado' : '' }}.</p>
        <div class="fields">
            <x-ui.field name="newEndsOn" label="Novo fim do contrato" type="date" wire:model="newEndsOn" hint="Em branco, o prazo continua como está." />
        </div>
    </fieldset>

    <fieldset>
        <legend>Valores por mês</legend>
        <p class="hint">Para o reajuste do índice, não use aditivo: use a tela de reajuste.</p>
        <div class="fields">
            <label class="check field-wide">
                <input type="checkbox" wire:model.live="changesAmounts">
                <span>Mudar os valores</span>
            </label>
            @if ($changesAmounts)
                <x-ui.field name="amountsStartOn" label="Valem a partir de" type="date" wire:model="amountsStartOn" hint="Cobrança já gerada não muda." required />
                <x-ui.field name="rent" label="Aluguel por mês" wire:model="rent" inputmode="decimal" autocomplete="off" required />
                <x-ui.field name="condoFee" label="Condomínio por mês" wire:model="condoFee" inputmode="decimal" autocomplete="off" />
                <x-ui.field name="propertyTax" label="IPTU por mês" wire:model="propertyTax" inputmode="decimal" autocomplete="off" />
                <x-ui.field name="discount" label="Desconto por mês" wire:model="discount" inputmode="decimal" autocomplete="off" />
            @endif
        </div>
    </fieldset>

    <fieldset>
        <legend>Outra mudança</legend>
        <p class="hint">O sistema não confere este texto com a lei. Mostre a um advogado.</p>
        <div class="fields">
            <x-ui.field name="other" label="O que as partes combinaram" wire:model="other" rows="5" maxlength="3000" multiline wide />
        </div>
    </fieldset>

    <div class="form-end">
        <x-ui.error name="addendum" />
        <button class="button" type="submit" wire:loading.attr="disabled">Criar aditivo</button>
        <p class="hint">Você confere o texto antes de enviar para assinatura.</p>
    </div>
</form>
