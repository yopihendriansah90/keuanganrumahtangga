@php
    $ready = $wallets->isNotEmpty() && $categories->isNotEmpty();
    $bag = $errors->getBag($modal ? 'catat-kas' : 'default');
@endphp

@if($modal)
    <x-management-dialog id="catat-kas" title="Catat Kas" :action="$ready ? $action : null">
        @include('cash-entry-fields')
        <p class="cash-entry-transfer"><a class="text-link" href="{{ route('transactions', ['jenis' => 'transfer']) }}">Transfer antar dompet</a></p>
    </x-management-dialog>
@elseif($ready)
    <form class="form-grid" method="post" action="{{ $action }}">
        @csrf
        @include('cash-entry-fields')
        <button class="button primary" type="submit">Simpan catatan</button>
    </form>
@else
    @include('cash-entry-fields')
@endif
