<section class="stack-tight" data-testid="guarantor">
    <h2>Fiador</h2>
    <x-ui.error name="guarantor" />

    @if (! is_null($guarantor))
        <dl class="facts">
            <div><dt>Nome</dt><dd>{{ $guarantor['name'] }}</dd></div>
            <div><dt>E-mail</dt><dd>{{ $guarantor['email'] }}</dd></div>
            <div><dt>Declarou</dt><dd>{{ $statement ?? 'Ainda não declarou o estado civil' }}</dd></div>
            @if (! is_null($spouse))
                <div><dt>Cônjuge</dt><dd>{{ $spouse['name'] }}, assina a autorização</dd></div>
            @endif
        </dl>
    @endif

    @if ($needsSpouse && is_null($spouse))
        <div class="notice" data-testid="spouse-warning">
            @if ($isSpouseWaived)
                <p><strong>O contrato diz que falta a autorização do cônjuge.</strong> A fiança pode ser anulada (Código Civil, arts. 1.647, III, e 1.649). Você ainda pode convidar o cônjuge.</p>
            @else
                <p><strong>Falta a autorização do cônjuge.</strong> Fora da separação absoluta de bens, a fiança de quem é casado depende dela e pode ser anulada sem ela (Código Civil, arts. 1.647, III, e 1.649).</p>
            @endif
        </div>
    @endif

    @if (! is_null($invitation))
        <p>Convite para <strong>{{ $invitation['email'] }}</strong>: <span @class(['error' => ! $invitation['isPending']])>{{ $invitation['status'] }}</span></p>
        <div class="actions" wire:cloak>
            <button class="button button-plain" type="button" wire:click="resend" wire:loading.attr="disabled"><x-icon.send /> Reenviar convite</button>
            <button class="button button-plain" type="button" wire:click="cancelInvitation" wire:loading.attr="disabled">Cancelar convite</button>
        </div>
    @elseif ($canInvite)
        <form class="stack-tight" wire:submit="invite" wire:cloak>
            <x-ui.field name="guarantorEmail" :label="is_null($guarantor) ? 'E-mail do fiador' : 'E-mail do cônjuge do fiador'" type="email" wire:model="guarantorEmail" maxlength="255" autocomplete="off" hint="O link do convite vai só para esse e-mail." required />
            <button class="button" type="submit" wire:loading.attr="disabled"><x-icon.mail /> {{ is_null($guarantor) ? 'Convidar fiador' : 'Convidar cônjuge' }}</button>
        </form>
    @endif

    <div class="actions" wire:cloak>
        @if ($needsSpouse && is_null($spouse) && ! $isSpouseWaived)
            <button class="button button-plain" type="button" wire:click="waiveSpouse" wire:loading.attr="disabled">Seguir sem o cônjuge</button>
        @endif
        @if (! is_null($guarantor))
            <button class="button button-plain" type="button" wire:click="remove" wire:confirm="Tirar o fiador deste contrato? O que ele declarou é apagado." wire:loading.attr="disabled"><x-icon.trash /> Tirar fiador</button>
        @endif
    </div>
</section>
