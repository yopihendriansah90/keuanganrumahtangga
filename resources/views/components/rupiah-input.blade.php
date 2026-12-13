@props(['name', 'label', 'id', 'value' => null, 'bag' => null, 'minimum' => 1])
@php($error = $bag?->first($name))
<label for="{{ $id }}">
    {{ $label }} <span class="visually-hidden">dalam rupiah</span>
    <span class="rupiah-control">
        <span class="rupiah-prefix" aria-hidden="true">Rp</span>
        <input type="text" inputmode="numeric" name="{{ $name }}" id="{{ $id }}"
            value="{{ \App\Support\Rupiah::input($value) }}" data-rupiah data-minimum="{{ $minimum }}"
            aria-describedby="{{ $id }}-hint {{ $id }}-error" @if($error) aria-invalid="true" @endif
            autocomplete="off" spellcheck="false" {{ $attributes }}>
    </span>
    <small id="{{ $id }}-hint">Rupiah bulat, contoh 1.000.000.</small>
    <small class="field-error" id="{{ $id }}-error" aria-live="polite">{{ $error }}</small>
</label>
