<div class="stack">
    <section class="stack-tight">
        <p class="address">{{ $address }}</p>
        <dl class="facts">
            <div><dt>Locador</dt><dd>{{ $landlord }}</dd></div>
            <div><dt>Locatário</dt><dd>{{ $tenant }}</dd></div>
            <div><dt>Fiador</dt><dd>{{ $guarantor }}</dd></div>
        </dl>
    </section>

    @if ($isGuarantor)
        <section class="stack-tight">
            <h2>O que você assume</h2>
            <p>O fiador paga o que o locatário não pagar: aluguel, encargos, multa e reparos, até a devolução do imóvel, inclusive depois do fim do prazo (Lei 8.245/1991, art. 39). Nada vale antes de você ler e assinar o contrato.</p>
        </section>

        <form class="form" wire:submit="save" wire:cloak>
            <x-ui.error name="declaration" />
            <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>
            <fieldset>
                <legend>Seu estado civil</legend>
                <p class="hint">Vai escrito no contrato do jeito que você declarar.</p>
                <div class="fields">
                    <x-ui.field name="maritalStatus" label="Estado civil" wire:model.live="maritalStatus" required>
                        <option value="">Escolha</option>
                        @foreach ($maritalStatuses as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-ui.field>
                    @if ($isMarried)
                        <x-ui.field name="propertyRegime" label="Regime de bens" wire:model.live="propertyRegime" hint="Está na certidão de casamento." wide required>
                            <option value="">Escolha</option>
                            @foreach ($regimes as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-ui.field>
                    @endif
                    @if ($isMarried && $needsSpouse)
                        <p class="notice field-wide" data-testid="spouse-warning"><strong>O seu cônjuge precisa autorizar.</strong> Fora da separação absoluta de bens, a fiança sem a autorização dele pode ser anulada (Código Civil, arts. 1.647, III, e 1.649). O locador vai convidar o seu cônjuge ou escrever no contrato que a autorização falta.</p>
                    @endif
                </div>
            </fieldset>
            <div class="form-end">
                <button class="button" type="submit" wire:loading.attr="disabled">Guardar declaração</button>
            </div>
        </form>
    @else
        <section class="stack-tight">
            <h2>O que você autoriza</h2>
            <p>O seu cônjuge vai ser fiador deste contrato, e a lei pede a sua autorização (Código Civil, art. 1.647, III). Assinar só para autorizar não faz de você fiador.</p>
            <p>O contrato aparece aqui para você ler quando o locador enviar.</p>
        </section>
    @endif
</div>
