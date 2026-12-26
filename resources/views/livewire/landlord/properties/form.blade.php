<form class="form" wire:submit="save" wire:cloak>
    <fieldset>
        <legend>Como você chama</legend>
        <div class="fields">
            <x-ui.field name="propertyName" label="Apelido do imóvel" wire:model="propertyName" maxlength="80" hint="Aparece nas listas e no recibo. Exemplo: Casa da praia." wide required />
        </div>
    </fieldset>
    <fieldset>
        <legend>Endereço</legend>
        <p class="hint">Vai igual para o contrato. Contrato já enviado não muda.</p>
        <div class="fields">
            <x-ui.field name="postalCode" label="CEP" wire:model="postalCode" inputmode="numeric" autocomplete="off" maxlength="9" placeholder="00000-000" required />
            <x-ui.field name="street" label="Rua" wire:model="street" maxlength="255" autocomplete="off" wide required />
            <x-ui.field name="streetNumber" label="Número" wire:model="streetNumber" maxlength="20" autocomplete="off" required />
            <x-ui.field name="complement" label="Complemento, se tiver" wire:model="complement" maxlength="80" autocomplete="off" />
            <x-ui.field name="district" label="Bairro" wire:model="district" maxlength="80" autocomplete="off" required />
            <x-ui.field name="city" label="Cidade" wire:model="city" maxlength="80" autocomplete="off" required />
            <x-ui.field name="state" label="Estado" wire:model="state" required>
                <option value="">Escolha</option>
                @foreach ($states as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </x-ui.field>
        </div>
    </fieldset>
    <div class="form-end">
        <button class="button" type="submit" wire:loading.attr="disabled">
            <span wire:loading.remove>Salvar imóvel</span><span wire:loading>Salvando…</span>
        </button>
    </div>
</form>
