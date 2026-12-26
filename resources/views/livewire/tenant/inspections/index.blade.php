<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhuma vistoria ainda">
            <p>O locador começa a vistoria. Quando ela existir, você confere as fotos aqui, manda as suas e aceita.</p>
            <a class="button button-plain" href="{{ route('tenant.dashboard') }}">Voltar para o aluguel</a>
        </x-ui.empty>
    @else
        <ul class="slips">
            @foreach ($rows as $row)
                <li class="slip" wire:key="inspection-{{ $row['id'] }}">
                    <a href="{{ route('tenant.inspections.show', $row['id']) }}">{{ $row['label'] }}</a>
                    <span class="soft">{{ $row['property'] }}, {{ mb_strtolower($row['status']) }}</span>
                    @if ($row['needsMe'])
                        <strong>Confira</strong>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
