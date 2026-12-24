<form class="form" wire:submit="save" wire:cloak>
    <x-ui.error name="lease" />

    @if (empty($properties))
        <p>Para criar um contrato, é preciso ter um imóvel cadastrado.</p>
    @endif

    <x-ui.field name="propertyId" label="Imóvel" wire:model="propertyId" required>
        <option value="">Escolha</option>
        @foreach ($properties as $id => $name)
            <option value="{{ $id }}">{{ $name }}</option>
        @endforeach
    </x-ui.field>
    <x-ui.field name="tenantEmail" label="E-mail do locatário" type="email" wire:model="tenantEmail" hint="A pessoa precisa ter conta com este e-mail confirmado." required />
    <x-ui.field name="startsOn" label="Começo" type="date" wire:model="startsOn" required />
    <x-ui.field name="endsOn" label="Fim" type="date" wire:model="endsOn" required />
    <x-ui.field name="rent" label="Aluguel por mês (R$)" wire:model="rent" inputmode="decimal" placeholder="1.850,00" required />
    <x-ui.field name="condoFee" label="Condomínio por mês (R$)" wire:model="condoFee" inputmode="decimal" />
    <x-ui.field name="propertyTax" label="IPTU por mês (R$)" wire:model="propertyTax" inputmode="decimal" />
    <x-ui.field name="discount" label="Desconto por mês (R$)" wire:model="discount" inputmode="decimal" />
    <x-ui.field name="guaranteeType" label="Garantia" wire:model="guaranteeType" hint="A lei aceita uma só por contrato (Lei 8.245/1991, art. 37, parágrafo único).">
        @foreach ($guarantees as $guarantee)
            <option value="{{ $guarantee['value'] }}">{{ $guarantee['label'] }}</option>
        @endforeach
    </x-ui.field>
    <x-ui.field name="billingMode" label="Quando o aluguel vence" wire:model="billingMode">
        @foreach ($billingModes as $billingMode)
            <option value="{{ $billingMode['value'] }}">{{ $billingMode['label'] }}</option>
        @endforeach
    </x-ui.field>
    <x-ui.field name="dueDay" label="Dia do vencimento" type="number" min="1" max="31" wire:model="dueDay" required />

    <button class="button" type="submit" wire:loading.attr="disabled">Salvar rascunho</button>
</form>
