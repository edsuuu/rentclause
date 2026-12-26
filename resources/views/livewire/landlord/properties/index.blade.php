<div class="stack">
    @if (empty($rows))
        <x-ui.empty title="Nenhum imóvel ainda">
            <p>O contrato, as fotos e as cobranças ficam ligados ao imóvel. Comece pelo endereço.</p>
        </x-ui.empty>
    @else
        <ul class="places">
            @foreach ($rows as $row)
                <li class="place" wire:key="property-{{ $row['id'] }}">
                    @if (is_null($row['photoUrl']))
                        <span class="place-photo place-photo-empty"><x-icon.camera /><span>Sem foto</span></span>
                    @else
                        <img class="place-photo" src="{{ $row['photoUrl'] }}" alt="" loading="lazy">
                    @endif
                    <div class="place-text">
                        <h2><a href="{{ route('landlord.properties.show', $row['id']) }}">{{ $row['name'] }}</a></h2>
                        <p>{{ $row['address'] }}</p>
                    </div>
                    <p class="place-state">
                        @if (is_null($row['tenant']))
                            <strong>Sem contrato ativo</strong>
                        @else
                            <strong class="paid">Alugado</strong> para {{ $row['tenant'] }}, até {{ $row['endsOn'] }}
                        @endif
                    </p>
                </li>
            @endforeach
        </ul>
        {{ $properties->links('components.ui.pagination') }}
    @endif
</div>
