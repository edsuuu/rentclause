@props(['name', 'label', 'hint' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    @if ($slot->isEmpty())
        <input id="{{ $name }}" name="{{ $name }}" {{ $attributes }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @else
        <select id="{{ $name }}" name="{{ $name }}" {{ $attributes }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
            {{ $slot }}
        </select>
    @endif
    @if (! is_null($hint))
        <p class="soft">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
