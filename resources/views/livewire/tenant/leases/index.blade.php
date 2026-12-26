<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhum contrato ainda">
            <p>Ele aparece aqui quando o locador enviar para você ler e assinar.</p>
        </x-ui.empty>
    @else
        <ul class="papers">
            @foreach ($rows as $row)
                <li class="sheet sheet-body" wire:key="lease-{{ $row['id'] }}">
                    <h2>{{ $row['property'] }}</h2>
                    <dl class="facts">
                        <div><dt>Locador</dt><dd>{{ $row['landlord'] }}</dd></div>
                        <div><dt>Prazo</dt><dd>{{ $row['period'] }}</dd></div>
                        <div><dt>Situação</dt><dd>{{ $row['status'] }}</dd></div>
                    </dl>
                    <a @class(['button', 'button-plain' => ! $row['needsSignature']]) href="{{ route('tenant.leases.show', $row['id']) }}">{{ $row['needsSignature'] ? 'Ler e assinar' : 'Abrir contrato' }}<span class="sr-only">: {{ $row['property'] }}</span></a>
                </li>
            @endforeach
        </ul>
        {{ $leases->links('components.ui.pagination') }}
    @endif
</div>
