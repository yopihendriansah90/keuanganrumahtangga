@props(['bag', 'dialog', 'name', 'label', 'value' => null])

<label>
    {{ $label }}
    <input name="{{ $name }}" value="{{ is_scalar($value) ? $value : '' }}"
        aria-describedby="{{ $dialog }}-{{ $name }}-error" @if($bag->has($name)) aria-invalid="true" @endif {{ $attributes }}>
    <small class="field-error" id="{{ $dialog }}-{{ $name }}-error">{{ $bag->first($name) }}</small>
</label>
