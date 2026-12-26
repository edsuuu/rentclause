@if ($paginator->hasPages())
    <nav class="pages" aria-label="Páginas">
        <button class="button button-plain" type="button" wire:click="previousPage" @disabled($paginator->onFirstPage())>Anterior</button>
        <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        <button class="button button-plain" type="button" wire:click="nextPage" @disabled(! $paginator->hasMorePages())>Próxima</button>
    </nav>
@endif
