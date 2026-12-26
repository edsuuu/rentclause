@props(['links'])
<ul {{ $attributes->class('nav') }}>
    @foreach ($links as $link)
        <li>
            <a @class(['nav-link', 'nav-link-current' => $link['isCurrent']]) href="{{ $link['url'] }}" @if ($link['isCurrent']) aria-current="page" @endif>
                <x-dynamic-component :component="$link['icon']" />
                <span>{{ $link['label'] }}</span>
            </a>
        </li>
    @endforeach
</ul>
