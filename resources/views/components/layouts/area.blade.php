@props(['title', 'area'])
<x-layouts.base :title="$title">
    <header class="topbar">
        <strong>{{ config('app.name') }}</strong>
        <nav class="flex flex-wrap gap-x-5" aria-label="Principal">
            @if ($area === 'landlord')
                <a href="{{ route('landlord.dashboard') }}">Painel do locador</a>
                <a href="{{ route('landlord.leases.create') }}">Novo contrato</a>
                <a href="{{ route('landlord.receipts') }}">Recibos</a>
                <a href="{{ route('tenant.dashboard') }}">Ir para a área do locatário</a>
            @else
                <a href="{{ route('tenant.dashboard') }}">Meu aluguel</a>
                <a href="{{ route('tenant.receipts') }}">Recibos</a>
                <a href="{{ route('landlord.dashboard') }}">Ir para a área do locador</a>
            @endif
        </nav>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="button button-plain" type="submit">Sair</button>
        </form>
    </header>
    <main class="shell">
        <h1>{{ $title }}</h1>
        {{ $slot }}
    </main>
</x-layouts.base>
