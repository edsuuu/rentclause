<div class="split split-lease">
    <article class="sheet sheet-lease sheet-body" data-testid="statement">
        @if ($canSend)
            <p class="soft">{{ $wasSent ? 'Como fica se você enviar de novo' : 'Prévia: o locatário ainda não viu' }}</p>
        @endif
        @include('contracts.termination')
    </article>

    <aside class="stack side">
        <p class="lease-status" data-testid="settlement-status">Acerto: <strong>{{ $status }}</strong></p>
        <p>O contrato já está encerrado, com ou sem a resposta do locatário.</p>

        @if (! is_null($answerReason))
            <div class="notice notice-bad">
                <p>O locatário contestou: {{ $answerReason }}</p>
            </div>
        @endif

        @if (! is_null($documentId))
            <a class="button button-plain" href="{{ route('documents.show', $documentId) }}"><x-icon.file-text /> Abrir o PDF enviado</a>
        @endif

        @if ($canSend)
            <form class="stack-tight" wire:submit="send" wire:cloak>
                <h2>O que só você sabe</h2>
                <x-ui.error name="settlement" />
                @if (! is_null($originalDeposit))
                    <x-ui.field name="deposit" label="Caução corrigida, em reais" wire:model.live.blur="deposit" inputmode="decimal" autocomplete="off" hint="Foram depositados {{ $originalDeposit }}. Leia na caderneta o saldo de hoje: o rendimento é do locatário." required />
                @endif
                <x-ui.field name="repairs" label="Reparos a cobrar, em reais" wire:model.live.blur="repairs" inputmode="decimal" autocomplete="off" hint="Desgaste do uso normal não se cobra (art. 23, III)." />
                <x-ui.field name="repairsNote" label="O que precisa de reparo" wire:model.live.blur="repairsNote" rows="4" maxlength="1000" multiline />
                <button class="button" type="submit" wire:loading.attr="disabled"><x-icon.send /> {{ $wasSent ? 'Enviar de novo' : 'Enviar ao locatário' }}</button>
            </form>
        @endif
    </aside>
</div>
