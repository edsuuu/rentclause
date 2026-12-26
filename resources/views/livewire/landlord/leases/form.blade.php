<div>
    @if (empty($properties))
        <x-ui.empty title="Falta o imóvel">
            <p>Para criar um contrato, é preciso ter um imóvel cadastrado.</p>
            <a class="button" href="{{ route('landlord.properties.create') }}">Cadastrar imóvel</a>
        </x-ui.empty>
    @else
        <form class="form" wire:submit="save" wire:cloak>
            <fieldset>
                <legend>Imóvel e inquilino</legend>
                <div class="fields">
                    <x-ui.field name="propertyId" label="Imóvel" wire:model="propertyId" wide required>
                        <option value="">Escolha</option>
                        @foreach ($properties as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-ui.field>
                    <x-ui.field name="tenantEmail" label="E-mail do locatário" type="email" wire:model="tenantEmail" maxlength="255" autocomplete="off" :readonly="$isEditing" :class="$isEditing ? 'fixed-value' : ''" :hint="$isEditing ? 'Para alugar a outra pessoa, crie um contrato novo.' : 'A pessoa recebe um convite neste endereço. O nome e o CPF dela só aparecem para você depois que ela aceitar.'" wide required />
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
                    <x-ui.field name="guaranteeType" label="Garantia" wire:model.live="guaranteeType" hint="A lei aceita uma só por contrato (Lei 8.245/1991, art. 37, parágrafo único).">
                        @foreach ($guarantees as $guarantee)
                            <option value="{{ $guarantee['value'] }}">{{ $guarantee['label'] }}</option>
                        @endforeach
                    </x-ui.field>
                    @if ($guaranteeType === 'deposit')
                        <x-ui.field name="deposit" label="Valor da caução" wire:model="deposit" inputmode="decimal" autocomplete="off" hint="Até três aluguéis, em caderneta de poupança (art. 38, § 2º)." required />
                    @elseif ($guaranteeType === 'guarantor')
                        <p class="notice">Você convida o fiador pelo e-mail dele no rascunho, depois que o locatário aceitar.</p>
                    @endif
                    <x-ui.field name="billingMode" label="Quando o aluguel vence" wire:model="billingMode" wide>
                        @foreach ($billingModes as $billingMode)
                            <option value="{{ $billingMode['value'] }}">{{ $billingMode['label'] }}</option>
                        @endforeach
                    </x-ui.field>
                    <x-ui.field name="dueDay" label="Dia do vencimento" type="number" min="1" max="31" wire:model="dueDay" hint="Em mês sem esse dia, vale o último." required />
                </div>
            </fieldset>

            <fieldset>
                <legend>Atraso, reajuste e saída</legend>
                <p class="hint">Em branco, a cláusula não cobra nada.</p>
                <div class="fields">
                    <x-ui.field name="fine" label="Multa por atraso (%)" wire:model="fine" inputmode="decimal" placeholder="2" autocomplete="off" hint="Uma vez, até 10%." />
                    <x-ui.field name="interest" label="Juros por atraso ao mês (%)" wire:model="interest" inputmode="decimal" placeholder="1" autocomplete="off" hint="Contados por dia, até 1% ao mês." />
                    <x-ui.field name="adjustmentIndex" label="Índice do reajuste anual" wire:model="adjustmentIndex">
                        @foreach ($indexes as $index)
                            <option value="{{ $index['value'] }}">{{ $index['label'] }}</option>
                        @endforeach
                    </x-ui.field>
                    <x-ui.field name="exitFineRents" label="Multa de saída, em aluguéis" type="number" min="0" max="12" wire:model="exitFineRents" placeholder="3" hint="Diminui na proporção do tempo cumprido (art. 4º)." />
                    <label class="check field-wide">
                        <input type="checkbox" wire:model="keepsRentOnNegativeIndex">
                        <span>Manter o aluguel se o índice do ano for negativo</span>
                    </label>
                </div>
            </fieldset>

            <div class="form-end">
                <x-ui.error name="lease" />
                <button class="button" type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ $submitLabel }}</span><span wire:loading>Salvando…</span>
                </button>
                <p class="hint">{{ $isEditing ? 'Nada é enviado para assinatura agora.' : 'Quando a pessoa aceitar, você confere o texto antes de enviar para assinatura.' }}</p>
            </div>
        </form>
    @endif
</div>
