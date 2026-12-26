<div class="stack">
    <p role="status" @class(['notice notice-good' => $notice !== ''])>{{ $notice }}</p>
    <x-ui.error name="offer" />

    @if (! empty($offers))
        <section>
            <h2>Convites para você</h2>
            <ul class="invites">
                @foreach ($offers as $offer)
                    <li class="invite" wire:key="offer-{{ $offer['id'] }}" data-testid="offer">
                        <x-icon.mail />
                        <div>
                            <p><strong>{{ $offer['landlord'] }}</strong> quer a sua ajuda com os imóveis.</p>
                            <p class="soft">Permissão: {{ $offer['permissions'] }}.</p>
                        </div>
                        <div class="actions" wire:cloak>
                            <button class="button" type="button" wire:click="accept({{ $offer['id'] }})" wire:loading.attr="disabled">Aceitar convite</button>
                            <button class="button button-plain" type="button" wire:click="leave({{ $offer['id'] }})" wire:loading.attr="disabled">Recusar</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (! empty($administrations))
        <section>
            <h2>Quem você ajuda</h2>
            <ul class="invites">
                @foreach ($administrations as $administration)
                    <li class="invite" wire:key="administration-{{ $administration['id'] }}" data-testid="administration">
                        <x-icon.users />
                        <div>
                            <p><strong>{{ $administration['landlord'] }}</strong></p>
                            <p class="soft">Permissão: {{ $administration['permissions'] }}.</p>
                        </div>
                        <div class="actions" wire:cloak>
                            <button class="button button-plain" type="button" wire:click="leave({{ $administration['id'] }})" wire:confirm="Deixar de administrar? Para voltar, a pessoa precisa convidar de novo.">Deixar de administrar</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($canInvite)
        <div class="split">
            <section class="stack-tight">
                <h2>Quem ajuda você</h2>
                @forelse ($managers as $manager)
                    <form class="sheet sheet-body" wire:key="manager-{{ $manager['id'] }}" wire:submit="change({{ $manager['id'] }})" data-testid="manager">
                        <div>
                            <h3>{{ $manager['name'] ?? $manager['email'] }}</h3>
                            <p class="soft">{{ is_null($manager['since']) ? 'Convite enviado, ainda sem resposta' : $manager['email'].', desde '.$manager['since'] }}</p>
                        </div>
                        <fieldset class="checks">
                            <legend class="sr-only">Permissões de {{ $manager['email'] }}</legend>
                            @foreach ($options as $option)
                                <label class="check">
                                    <input type="checkbox" value="{{ $option['value'] }}" wire:model="granted.{{ $manager['id'] }}">
                                    <span>{{ $option['label'] }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <x-ui.error name="granted.{{ $manager['id'] }}" />
                        <div class="actions" wire:cloak>
                            <button class="button button-plain" type="submit" wire:loading.attr="disabled">Mudar permissões</button>
                            <button class="button button-plain" type="button" wire:click="revoke({{ $manager['id'] }})" wire:confirm="Tirar o acesso agora?" wire:loading.attr="disabled"><x-icon.trash /> Tirar acesso</button>
                        </div>
                    </form>
                @empty
                    <p>Só você cuida dos seus imóveis. Um administrador vê e faz apenas o que você marcar, e perde o acesso na hora em que você tirar.</p>
                @endforelse
            </section>

            <form class="stack-tight" wire:submit="invite" wire:cloak>
                <h2>Convidar administrador</h2>
                <x-ui.field name="email" label="E-mail da pessoa" type="email" wire:model="email" autocomplete="off" maxlength="255" required />
                <fieldset class="checks">
                    <legend>O que ela pode</legend>
                    @foreach ($options as $option)
                        <label class="check">
                            <input type="checkbox" value="{{ $option['value'] }}" wire:model="permissions">
                            <span><strong>{{ $option['label'] }}</strong><br><span class="hint">{{ $option['description'] }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
                <x-ui.error name="permissions" />
                <button class="button" type="submit" wire:loading.attr="disabled"><x-icon.send /> Enviar convite</button>
            </form>
        </div>
    @endif

    @if (! empty($entries))
        <section>
            <h2>O que os outros fizeram nos seus imóveis</h2>
            <ul class="tasks">
                @foreach ($entries as $entry)
                    <li wire:key="entry-{{ $entry['id'] }}"><span>{{ $entry['text'] }}</span> <span class="soft">{{ $entry['at'] }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
