<div class="split">
    <div class="stack">
        <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>
        <p role="status" wire:loading wire:target="uploads">Enviando…</p>
        <x-ui.error name="inspection" />

        @if ($isMissingEntry)
            <p class="notice">Este contrato não tem vistoria de entrada, então não há com o que comparar.</p>
        @endif

        @forelse ($rooms as $room)
            <section class="room" wire:key="room-{{ $loop->index }}-{{ $room['now']['id'] ?? 'entry' }}" data-testid="room">
                <h2>{{ $room['name'] }}</h2>
                @if ($isComparing)
                    <div class="compare">
                        <x-inspection-side :side="$room['before']" title="Na entrada" :room="$room['name']">
                            <p>{{ $room['before']['notes'] ?? '' }}</p>
                        </x-inspection-side>
                        <x-inspection-side :side="$room['now']" title="Na saída" :room="$room['name']" :can-remove="! $isLocked">
                            @if ($isLocked)
                                <p>{{ $room['now']['notes'] }}</p>
                            @endif
                        </x-inspection-side>
                    </div>
                @else
                    <x-inspection-side :side="$room['now']" :title="null" :room="$room['name']" :can-remove="! $isLocked">
                        @if ($isLocked)
                            <p>{{ $room['now']['notes'] }}</p>
                        @endif
                    </x-inspection-side>
                @endif

                @if (! $isLocked && ! is_null($room['now']))
                    <div class="fields" wire:cloak>
                        <div class="drop">
                            @if ($room['now']['isFull'])
                                <p>Este cômodo já tem {{ $maxPhotos }} fotos, que é o limite.</p>
                            @else
                                <label for="uploads-{{ $room['now']['id'] }}"><x-icon.image-plus /> <span>Enviar fotos<span class="sr-only"> de {{ $room['name'] }}</span></span></label>
                                <input id="uploads-{{ $room['now']['id'] }}" type="file" multiple accept="image/jpeg,image/png,image/webp" wire:model="uploads.{{ $room['now']['id'] }}" aria-describedby="uploads-{{ $room['now']['id'] }}-hint" wire:loading.attr="disabled" wire:target="uploads">
                                <p class="hint" id="uploads-{{ $room['now']['id'] }}-hint">JPEG, PNG ou WebP de até 10 MB. As duas partes veem.</p>
                            @endif
                            @error("uploads.{$room['now']['id']}")
                                <p class="error" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        <form class="stack-tight" wire:submit="saveNotes({{ $room['now']['id'] }})">
                            <x-ui.field name="notes.{{ $room['now']['id'] }}" label="Como está {{ $room['name'] }}" wire:model="notes.{{ $room['now']['id'] }}" :maxlength="$maxNotes" rows="3" multiline />
                            <div class="actions">
                                <button class="button button-plain" type="submit" wire:loading.attr="disabled">Guardar descrição</button>
                                @if (empty($room['now']['photos']))
                                    <button class="button button-plain" type="button" wire:click="removeRoom({{ $room['now']['id'] }})" wire:confirm="Tirar este cômodo da vistoria?"><x-icon.trash /> Tirar cômodo</button>
                                @endif
                            </div>
                        </form>
                    </div>
                @endif
            </section>
        @empty
            <x-ui.empty title="Comece pelo primeiro cômodo">
                <p>Escreva o nome dele, mande as fotos e descreva o que já tem marca de uso.</p>
            </x-ui.empty>
        @endforelse

        @if (! $isLocked)
            <form class="stack-tight" wire:submit="addRoom" wire:cloak>
                <x-ui.field name="roomName" label="Novo cômodo" wire:model="roomName" maxlength="60" autocomplete="off" hint="Por exemplo: cozinha." required />
                <button class="button" type="submit" wire:loading.attr="disabled"><x-icon.plus /> Incluir cômodo</button>
            </form>
        @endif
    </div>

    <aside class="stack side">
        <p class="lease-status" data-testid="inspection-status">{{ $status }}</p>
        <div>
            <h2>{{ $property }}</h2>
            <p class="soft">{{ $address }}</p>
        </div>
        <ul class="signatures">
            @foreach ($parties as $party)
                <li data-testid="party">
                    <span class="signature-name">{{ $party['name'] }}</span>
                    <span class="soft">{{ $party['role'] }}, {{ is_null($party['acceptedAt']) ? 'ainda não aceitou' : 'aceitou em '.$party['acceptedAt'] }}</span>
                </li>
            @endforeach
        </ul>

        @if ($isLocked)
            <p class="sealed"><x-icon.lock /> <span>Travada em {{ $lockedAt }}. Ninguém muda foto nem texto.</span></p>
        @elseif ($canAccept)
            <section class="stack-tight" wire:cloak>
                <p>Confira todos os cômodos. Quando os dois aceitarem, a vistoria trava. Se alguém mudar algo antes, o aceite se desfaz.</p>
                <x-ui.error name="accept" />
                <button class="button button-big" type="button" wire:click="accept({{ $revision }})" wire:confirm="Aceitar a vistoria como está na tela?" wire:loading.attr="disabled"><x-icon.check /> Aceitar vistoria</button>
            </section>
        @elseif ($isManager)
            <p class="notice">Você monta a vistoria. Quem aceita é o locador e o locatário.</p>
        @else
            <p>Você já aceitou. Se mudar algo, precisa aceitar de novo.</p>
        @endif
    </aside>
</div>
