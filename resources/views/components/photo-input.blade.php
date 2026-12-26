<div class="drop">
    <label for="photo"><x-icon.image-plus /> <span>Foto, se ajudar</span></label>
    <input id="photo" type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" aria-describedby="photo-hint">
    <p class="hint" id="photo-hint">JPEG, PNG ou WebP de até 10 MB.</p>
    <p role="status" wire:loading wire:target="photo">Enviando a foto…</p>
    <x-ui.error name="photo" />
</div>
