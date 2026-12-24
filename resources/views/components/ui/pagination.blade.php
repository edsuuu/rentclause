@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center gap-3" aria-label="Páginas">
        @if (! $paginator->onFirstPage())
            <button class="button button-plain" type="button" wire:click="previousPage">Anterior</button>
        @endif
        <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <button class="button button-plain" type="button" wire:click="nextPage">Próxima</button>
        @endif
    </nav>
@endif
