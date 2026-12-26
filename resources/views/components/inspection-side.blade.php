@props(['side', 'title', 'room', 'canRemove' => false])
<div class="stack-tight">
    @if (! is_null($title))
        <h4>{{ $title }}</h4>
    @endif
    @if (is_null($side))
        <p class="soft">Este cômodo não está aqui.</p>
    @else
        @if (empty($side['photos']))
            <p class="soft">Sem foto.</p>
        @else
            <ul class="shots">
                @foreach ($side['photos'] as $photo)
                    <li wire:key="photo-{{ $photo['id'] }}">
                        <a href="{{ $photo['url'] }}" target="_blank" rel="noopener">
                            <img src="{{ $photo['url'] }}" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" loading="lazy" alt="{{ $room }}, foto {{ $loop->iteration }}, enviada por {{ $photo['author'] }}">
                        </a>
                        @if ($canRemove && $photo['isMine'])
                            <button class="button button-plain" type="button" wire:click="removePhoto({{ $photo['id'] }})" wire:confirm="Apagar esta foto? Não dá para desfazer." wire:cloak>
                                <x-icon.trash /> Apagar<span class="sr-only"> a foto {{ $loop->iteration }} de {{ $room }}</span>
                            </button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $slot }}
    @endif
</div>
