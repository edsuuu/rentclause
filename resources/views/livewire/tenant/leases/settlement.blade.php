<div>
    @if (is_null($term))
        <x-ui.empty title="O locador ainda prepara o acerto">
            <p>O contrato já está encerrado e nenhuma cobrança nova nasce. A conta final aparece aqui quando ele enviar, e você recebe um e-mail.</p>
            <a class="button button-plain" href="{{ route('tenant.leases.show', $leaseId) }}">Ver o contrato</a>
        </x-ui.empty>
    @else
        <div class="split split-lease">
            <article class="sheet sheet-lease sheet-body" data-testid="statement">
                @include('contracts.termination')
            </article>

            <aside class="stack side">
                <p class="lease-status" data-testid="settlement-status">Acerto: <strong>{{ $status }}</strong></p>
                @if (! is_null($answerReason))
                    <p class="notice">Você contestou: {{ $answerReason }}</p>
                @endif
                <a class="button button-plain" href="{{ route('documents.show', $documentId) }}"><x-icon.file-text /> Abrir em PDF</a>

                @if ($canAnswer)
                    <section class="stack-tight" wire:cloak>
                        <h2>Confira cada valor</h2>
                        <p>Aceitar não paga nada por aqui. A conta e a sua resposta ficam guardadas.</p>
                        <button class="button" type="button" wire:click="accept" wire:confirm="Aceitar este acerto? Depois disso, a conta não muda mais." wire:loading.attr="disabled"><x-icon.check /> Aceitar o acerto</button>
                    </section>
                    <form class="stack-tight" wire:submit="dispute" wire:cloak>
                        <x-ui.field name="reason" label="O que está errado" wire:model="reason" maxlength="255" multiline required />
                        <button class="button button-plain" type="submit" wire:loading.attr="disabled">Contestar</button>
                    </form>
                @endif
            </aside>
        </div>
    @endif
</div>
