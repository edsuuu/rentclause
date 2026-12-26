<x-layouts.base :title="$title">
    <div @class(['area', 'area-landlord' => $isLandlord, 'area-tenant' => ! $isLandlord])>
        <header class="bar">
            <a class="brand" href="{{ $homeUrl }}">{{ config('app.name') }}</a>

            <nav class="bar-links" aria-label="Principal">
                <x-layouts.nav :links="$links" />
                <x-layouts.nav class="nav-more" :links="[...$moreLinks, ...$accountLinks]" />
                <x-layouts.logout />
            </nav>

            <details class="menu">
                <summary><x-icon.menu /> <span>Menu</span></summary>
                <nav class="menu-links" aria-label="Menu">
                    @if (! $hasTabs)
                        <x-layouts.nav :links="$links" />
                    @endif
                    <x-layouts.nav class="nav-more" :links="[...$moreLinks, ...$accountLinks]" />
                    <x-layouts.logout />
                </nav>
            </details>
        </header>

        <main class="page" id="conteudo" tabindex="-1">
            <div class="page-head">
                <h1>{{ $title }}</h1>
                {{ $actions ?? '' }}
            </div>
            <noscript>
                <p class="notice">O JavaScript está desligado. Dá para ler tudo; para preencher, enviar e assinar, ligue e recarregue.</p>
            </noscript>
            @if (session('status'))
                <p class="notice notice-good" role="status">{{ session('status') }}</p>
            @endif
            @if ($needsConsent)
                <p class="notice">O aviso de privacidade tem uma versão nova. <a href="{{ $accountUrl }}">Ler e aceitar em Conta</a></p>
            @endif
            {{ $slot }}
        </main>

        @if ($hasTabs)
            <nav class="tabs" aria-label="Atalhos">
                <x-layouts.nav :links="$links" />
            </nav>
        @endif
    </div>
</x-layouts.base>
