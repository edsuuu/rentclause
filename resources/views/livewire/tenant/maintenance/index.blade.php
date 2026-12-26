<div class="split">
    <section class="stack-tight">
        <h2>Os seus chamados</h2>
        @if (empty($rows))
            <p>Nenhum ainda. {{ empty($leases) ? 'Dá para abrir um quando o contrato estiver ativo.' : 'Quebrou alguma coisa? Conte no formulário.' }}</p>
        @else
            <ul class="slips">
                @foreach ($rows as $row)
                    <li class="slip" wire:key="request-{{ $row['id'] }}" data-testid="request">
                        <a href="{{ route('tenant.maintenance.show', $row['id']) }}">{{ $row['title'] }}</a>
                        <strong @class(['paid' => $row['isResolved']])>{{ $row['status'] }}</strong>
                        <span class="soft">{{ $row['property'] }}, aberto em {{ $row['openedOn'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if (! empty($leases))
        <form class="stack-tight sheet sheet-body" wire:submit="open" wire:cloak>
            <h2>Abrir um chamado</h2>
            @if (count($leases) > 1)
                <x-ui.field name="leaseId" label="Imóvel" wire:model="leaseId" required>
                    @foreach ($leases as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-ui.field>
            @endif
            <x-ui.field name="title" label="O que precisa de conserto" wire:model="title" maxlength="80" autocomplete="off" hint="Por exemplo: torneira da cozinha pingando." required />
            <x-ui.field name="body" label="Conte o que aconteceu" wire:model="body" maxlength="2000" rows="5" multiline required />
            <x-photo-input />
            <button class="button" type="submit" wire:loading.attr="disabled" wire:target="open, photo"><x-icon.send /> Abrir chamado</button>
        </form>
    @endif
</div>
