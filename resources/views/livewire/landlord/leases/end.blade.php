<form class="form" wire:submit="save" wire:confirm="Encerrar o contrato? Isso não se desfaz." wire:cloak>
    <p>{{ $property }}, com {{ $tenant }}. Nesse dia param as cobranças e os lembretes. O locatário não precisa entrar no sistema para você encerrar.</p>
    <p class="notice">Sem as chaves, não encerre por aqui: a posse só volta com a ação de despejo. Se o imóvel for abandonado depois de a ação começar, o locador pode entrar nele (Lei 8.245/1991, art. 66).</p>
    <fieldset>
        <legend>Chaves e motivo</legend>
        <p class="hint">O prazo vai até {{ $endsOn }}. Durante o prazo, a lei não deixa o locador retomar o imóvel (Lei 8.245/1991, art. 4º).</p>
        <div class="fields">
            <x-ui.field name="keysReturnedOn" label="Dia da entrega das chaves" type="date" :max="$today" wire:model="keysReturnedOn" hint="Só depois que as chaves voltaram." required />
            <x-ui.field name="endReason" label="Por que acabou" wire:model.live="endReason" required>
                <option value="">Escolha</option>
                @foreach ($reasons as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-ui.field>
            @if ($isRepossession)
                <x-ui.field name="basis" label="Em que artigo você se apoia" wire:model="basis" hint="Vai no termo como você declarar." wide required>
                    <option value="">Escolha</option>
                    @foreach ($bases as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-ui.field>
            @endif
            @if ($isVacated)
                <x-ui.field name="noticedOn" label="Dia do aviso por escrito" type="date" :max="$today" wire:model="noticedOn" hint="Em branco se ele saiu sem avisar." />
                <label class="check field-wide">
                    <input type="checkbox" wire:model="isJobTransfer">
                    <span>O empregador transferiu o locatário para outra cidade</span>
                </label>
            @endif
        </div>
    </fieldset>

    <div class="form-end">
        <x-ui.error name="end" />
        <button class="button" type="submit" wire:loading.attr="disabled">Encerrar contrato</button>
        <p class="hint">Depois vem o acerto final, com multa, reparos e caução.</p>
    </div>
</form>
