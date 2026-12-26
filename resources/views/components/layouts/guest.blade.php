@props(['title'])
<x-layouts.base :title="$title">
    <div class="door">
        <header class="door-side">
            <a class="brand" href="{{ url('/') }}">{{ config('app.name') }}</a>
            <p class="door-line">Aluguel do contrato ao recibo.</p>
            <ol class="rack-row door-rack" aria-hidden="true">
                @foreach (['jan', 'fev', 'mar'] as $month)
                    <li class="hook">
                        <span class="tag" data-state="{{ $loop->last ? 'open' : 'paid' }}">
                            <span class="tag-month">{{ $month }}</span>
                            @if ($loop->last)
                                <span class="tag-text">em aberto</span>
                            @else
                                <span class="stamp">Pago</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </header>
        <main class="door-main" id="conteudo" tabindex="-1">
            <h1>{{ $title }}</h1>
            {{ $slot }}
        </main>
    </div>
</x-layouts.base>
