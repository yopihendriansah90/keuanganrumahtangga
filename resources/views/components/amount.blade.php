@props(['value'])
<span {{ $attributes->class(['amount']) }}>{{ $value < 0 ? '−' : '' }}Rp {{ number_format(abs($value), 0, ',', '.') }}</span>
