@props(['label','value','icon','tone' => 'mint','note' => ''])
<article class="metric">
    <div class="metric-top"><h2>{{ $label }}</h2><span class="icon-tile {{ $tone }}"><x-icon :name="$icon" :size="19" /></span></div>
    <x-amount :value="$value" class="metric-value {{ $tone }}-text" />
    @if($note)<p>{{ $note }}</p>@endif
</article>
