<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhum chamado">
            <p>Quando um inquilino pedir um conserto, o pedido aparece aqui, com foto e conversa.</p>
        </x-ui.empty>
    @else
        <ul class="slips">
            @foreach ($rows as $row)
                <li class="slip" wire:key="request-{{ $row['id'] }}" data-testid="request">
                    <a href="{{ route('landlord.maintenance.show', $row['id']) }}">{{ $row['title'] }}</a>
                    <strong @class(['paid' => $row['isResolved']])>{{ $row['status'] }}</strong>
                    <span class="soft">{{ $row['property'] }}, {{ $row['tenant'] }}, aberto em {{ $row['openedOn'] }}</span>
                </li>
            @endforeach
        </ul>
        {{ $requests->links('components.ui.pagination') }}
    @endif
</div>
