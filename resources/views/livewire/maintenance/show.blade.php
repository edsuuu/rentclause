<div class="split" wire:poll.15s>
    <div class="stack">
        <ol class="thread">
            @foreach ($messages as $message)
                <li @class(['message', 'message-mine' => $message['isMine'], 'message-change' => ! is_null($message['newStatus'])]) wire:key="message-{{ $message['id'] }}" data-testid="message">
                    <p class="soft"><strong>{{ $message['author'] }}</strong>, {{ mb_strtolower($message['role']) }}, {{ $message['sentAt'] }}</p>
                    @if (! is_null($message['newStatus']))
                        <p>Mudou o chamado para <strong>{{ mb_strtolower($message['newStatus']) }}</strong>.</p>
                    @endif
                    @if (! is_null($message['body']))
                        <p class="message-text">{{ $message['body'] }}</p>
                    @endif
                    @if (! is_null($message['photoUrl']))
                        <a href="{{ $message['photoUrl'] }}" target="_blank" rel="noopener"><img src="{{ $message['photoUrl'] }}" width="{{ $message['photoWidth'] }}" height="{{ $message['photoHeight'] }}" loading="lazy" alt="Foto enviada por {{ $message['author'] }} em {{ $message['sentAt'] }}"></a>
                    @endif
                </li>
            @endforeach
        </ol>

        <form class="stack-tight" wire:submit="reply" wire:cloak>
            <x-ui.field name="body" label="A sua mensagem" wire:model="body" maxlength="2000" rows="4" multiline />
            <x-photo-input />
            <button class="button" type="submit" wire:loading.attr="disabled" wire:target="reply, photo"><x-icon.send /> Enviar mensagem</button>
        </form>
    </div>

    <aside class="stack side">
        <p class="lease-status" data-testid="request-status"><span @class(['paid' => $isResolved])>{{ $status }}</span></p>
        <dl class="facts">
            <div><dt>Imóvel</dt><dd>{{ $property }}</dd></div>
            <div><dt>Locatário</dt><dd>{{ $tenant }}</dd></div>
            <div><dt>Aberto em</dt><dd>{{ $openedOn }}</dd></div>
        </dl>
        <x-ui.error name="status" />
        @if (! empty($nextStatuses))
            <div class="actions" wire:cloak>
                @foreach ($nextStatuses as $next)
                    <button class="button button-plain" type="button" wire:key="status-{{ $next['value'] }}" wire:click="changeStatus('{{ $next['value'] }}')" wire:loading.attr="disabled" wire:target="changeStatus">{{ $next['label'] }}</button>
                @endforeach
            </div>
        @endif
    </aside>
</div>
