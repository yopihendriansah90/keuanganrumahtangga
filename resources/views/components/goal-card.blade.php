@props(['goal'])
@php($percentage = 100 * $goal->balance / $goal->target)
<div class="goal-summary">
    <div class="split"><strong>{{ $goal->name }}</strong><span class="chip amber"><x-icon name="lock" :size="13" /> Dompet khusus</span></div>
    <div class="split"><x-amount :value="$goal->balance" /><span class="muted">Target <x-amount :value="$goal->target" /></span></div>
    <progress max="100" value="{{ min(100, $percentage) }}" aria-label="Progres {{ $goal->name }}"></progress>
    <span class="muted">{{ number_format($percentage, 1, ',', '.') }}% tercapai</span>
</div>
