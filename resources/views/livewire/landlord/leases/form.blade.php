<div>
    @if (empty($properties))
        <x-ui.empty title="Falta o imóvel">
            <p>Para criar um contrato, é preciso ter um imóvel cadastrado.</p>
            <a class="button" href="{{ route('landlord.properties.create') }}">Cadastrar imóvel</a>
        </x-ui.empty>
    @else
        <form class="form" wire:submit="save" wire:cloak>
            <x-ui.error name="lease" />

            <fieldset>
                <legend>Imóvel e inquilino</legend>
                <div class="fields">
                    <x-ui.field name="propertyId" label="Imóvel" wire:model="propertyId" wide required>
                        <option value="">Escolha</option>
                        @foreach ($properties as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-ui.field>
                    <x-ui.field name="tenantEmail" label="E-mail do locatário" type="email" wire:model="tenantEmail" maxlength="255" autocomplete="off" hint="Se a pessoa ainda não tem conta, ela recebe um convite neste e-mail." wide required />
                </div>
            </fieldset>

            <fieldset>
                <legend>Prazo</legend>
                <div class="fields">
                    <x-ui.field name="startsOn" label="Começo" type="date" wire:model="startsOn" required />
                    <x-ui.field name="endsOn" label="Fim" type="date" wire:model="endsOn" required />
                </div>
            </fieldset>

            <fieldset>
                <legend>Valores por mês</legend>
                <p class="hint">Em reais. Cada um sai separado na cobrança e no recibo.</p>
                <div class="fields">
                    <x-ui.field name="rent" label="Aluguel por mês" wire:model="rent" inputmode="decimal" placeholder="1.850,00" autocomplete="off" required />
                    <x-ui.field name="condoFee" label="Condomínio por mês" wire:model="condoFee" inputmode="decimal" autocomplete="off" />
                    <x-ui.field name="propertyTax" label="IPTU por mês" wire:model="propertyTax" inputmode="decimal" autocomplete="off" />
                    <x-ui.field name="discount" label="Desconto por mês" wire:model="discount" inputmode="decimal" autocomplete="off" />
                </div>
            </fieldset>

            <fieldset>
                <legend>Garantia e vencimento</legend>
                <div class="fields">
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
                    <x-ui.field name="dueDay" label="Dia do vencimento" type="number" min="1" max="31" wire:model="dueDay" hint="Em mês sem esse dia, vale o último." required />
                </div>
            </fieldset>

            <div class="form-end">
                <button class="button" type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ $isInviting ? 'Salvar convite' : 'Salvar rascunho' }}</span><span wire:loading>Salvando…</span>
                </button>
                <p class="hint">{{ $isEditing || $isInviting ? 'Nada é enviado para assinatura agora.' : 'Você ainda confere o texto antes de enviar para assinatura.' }}</p>
            </div>
        </form>
    @endif
</div>
