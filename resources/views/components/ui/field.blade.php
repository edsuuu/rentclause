@props(['name', 'label', 'hint' => null, 'wide' => false, 'multiline' => false])
<div @class(['field', 'field-wide' => $wide])>
    <label for="{{ $name }}">{{ $label }}</label>
    @if ($multiline)
        <textarea id="{{ $name }}" name="{{ $name }}" {{ $attributes->merge(['rows' => 3]) }} aria-describedby="{{ $name }}-hint {{ $name }}-error" @error($name) aria-invalid="true" @enderror></textarea>
    @elseif ($slot->isEmpty())
        <input id="{{ $name }}" name="{{ $name }}" {{ $attributes }} aria-describedby="{{ $name }}-hint {{ $name }}-error" @error($name) aria-invalid="true" @enderror>
    @else
        <select id="{{ $name }}" name="{{ $name }}" {{ $attributes }} aria-describedby="{{ $name }}-hint {{ $name }}-error" @error($name) aria-invalid="true" @enderror>
            {{ $slot }}
        </select>
    @endif
    @if (! is_null($hint))
        <p class="hint" id="{{ $name }}-hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
