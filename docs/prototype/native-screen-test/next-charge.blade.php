<column class="w-full h-full items-center justify-center gap-4">
    <text class="text-2xl font-extrabold text-center">{{ $total }}</text>
    <text class="text-center">Vence em {{ $dueOn }}</text>
    <button @press="copyPix" a11y-label="Copiar código Pix">{{ $copied ? 'Código copiado' : 'Copiar Pix' }}</button>
</column>
