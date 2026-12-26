<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhuma fiança">
            <p>O contrato aparece aqui quando você aceita o convite do locador, que chega por e-mail.</p>
        </x-ui.empty>
    @else
        <ul class="papers">
            @foreach ($rows as $row)
                <li class="sheet sheet-body" wire:key="lease-{{ $row['id'] }}">
                    <h2>{{ $row['property'] }}</h2>
                    <dl class="facts">
                        <div><dt>Você é</dt><dd>{{ $row['role'] }}</dd></div>
                        <div><dt>Locatário</dt><dd>{{ $row['tenant'] }}</dd></div>
                        <div><dt>Locador</dt><dd>{{ $row['landlord'] }}</dd></div>
                        <div><dt>Situação</dt><dd>{{ $row['status'] }}</dd></div>
                    </dl>
                    <a class="button" href="{{ route('guarantor.leases.show', $row['id']) }}">{{ $row['action'] }}<span class="sr-only">: {{ $row['property'] }}</span></a>
                </li>
            @endforeach
        </ul>
        {{ $leases->links('components.ui.pagination') }}
    @endif
</div>
