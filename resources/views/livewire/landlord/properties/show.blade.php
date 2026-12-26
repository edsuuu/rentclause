<div class="split">
    <section class="stack" aria-labelledby="photos-title">
        <h2 id="photos-title">Fotos</h2>

        @if ($canAddPhoto)
            <div class="drop" wire:cloak>
                <label for="uploads"><x-icon.image-plus /> <span>Enviar fotos</span></label>
                <input id="uploads" type="file" multiple accept="image/jpeg,image/png,image/webp" wire:model="uploads" aria-describedby="uploads-hint" wire:loading.attr="disabled" wire:target="uploads">
                <p class="hint" id="uploads-hint">JPEG, PNG ou WebP de até 10 MB cada. Só você vê estas fotos.</p>
            </div>
        @else
            <p class="hint">O imóvel já tem {{ $maxPhotos }} fotos, que é o limite. Apague uma para enviar outra.</p>
        @endif

        <p role="status" @class(['notice notice-good' => $uploaded !== ''])>{{ $uploaded }}</p>
        <p role="status" wire:loading wire:target="uploads">Enviando…</p>
        @if ($errors->any())
            <ul class="notice notice-bad" role="alert">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        @if (empty($photos))
            <x-ui.empty title="Sem fotos">
                <p>Uma foto da frente ajuda você a achar o imóvel na lista. Ela não vai para o contrato.</p>
            </x-ui.empty>
        @else
            <ul class="photos">
                @foreach ($photos as $photo)
                    <li wire:key="photo-{{ $photo['id'] }}">
                        <img src="{{ $photo['url'] }}" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" alt="Foto {{ $loop->iteration }} de {{ $property->name }}" loading="lazy">
                        <button class="button button-plain" type="button" wire:click="removePhoto({{ $photo['id'] }})" wire:confirm="Apagar esta foto? Não dá para desfazer." wire:cloak>
                            <x-icon.trash /> Apagar<span class="sr-only"> a foto {{ $loop->iteration }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <aside class="stack">
        <section class="sheet sheet-body">
            <h2>Endereço</h2>
            <p>{{ $address }}</p>
        </section>
        <section class="sheet sheet-body">
            <h2>Contratos deste imóvel</h2>
            @if (empty($leases))
                <p>Nenhum ainda.</p>
            @else
                <ul class="tasks">
                    @foreach ($leases as $lease)
                        <li wire:key="lease-{{ $lease['id'] }}">
                            <a href="{{ route('landlord.leases.show', $lease['id']) }}">{{ $lease['tenant'] }}</a>
                            <span class="soft">{{ $lease['status'] }}, {{ $lease['period'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </aside>
</div>
