<div class="stack">
    <x-ui.error name="inspection" />
    @if (empty($rows))
        <x-ui.empty title="Nenhuma vistoria ainda">
            <p>Com o contrato ativo, você fotografa cada cômodo na entrada e na saída, e as duas partes aceitam.</p>
            <a class="button button-plain" href="{{ route('landlord.leases.index') }}">Ver contratos</a>
        </x-ui.empty>
    @else
        <div class="papers">
            @foreach ($rows as $row)
                <article class="sheet sheet-body" wire:key="lease-{{ $row['id'] }}" data-testid="lease">
                    <div>
                        <h2>{{ $row['property'] }}</h2>
                        <p class="soft">{{ $row['tenant'] }}, contrato {{ mb_strtolower($row['lease']) }}</p>
                    </div>
                    <dl class="facts facts-wide">
                        @foreach ($row['inspections'] as $inspection)
                            <div>
                                <dt>{{ $inspection['label'] }}</dt>
                                <dd>
                                    @if (! is_null($inspection['id']))
                                        <a href="{{ route('landlord.inspections.show', $inspection['id']) }}">{{ $inspection['status'] }}<span class="sr-only">: {{ $inspection['label'] }} de {{ $row['property'] }}</span></a>
                                    @elseif ($inspection['canStart'])
                                        <button class="button button-plain" type="button" wire:click="start({{ $row['id'] }}, '{{ $inspection['kind'] }}')" wire:loading.attr="disabled" wire:cloak>Começar<span class="sr-only"> a {{ $inspection['label'] }} de {{ $row['property'] }}</span></button>
                                    @else
                                        Não foi feita
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </article>
            @endforeach
        </div>
        {{ $leases->links('components.ui.pagination') }}
    @endif
</div>
