@extends('layout', ['title' => 'Transfer'])
@section('content')
<header class="page-heading">
    <div><h1>Transfer Antar Dompet</h1><p class="muted">Pindahkan saldo antar dompet dalam rumah tangga.</p></div>
    <a class="button" href="{{ route('transactions') }}" data-open-dialog="catat-kas" aria-haspopup="dialog">Pemasukan / pengeluaran</a>
</header>
<section class="panel form-narrow">
    @if($wallets->isEmpty())
        <p class="empty">Siapkan dompet yang dapat Anda gunakan. <a class="text-link" href="{{ route('wallets') }}">Buka Dompet &amp; Rekening</a></p>
    @else
        @php
            $bag = $errors->getBag('default');
            $value = fn ($field, $default = null) => $bag->any() ? old($field, $default) : $default;
        @endphp
        <form class="form-grid" method="post" action="{{ route('transfers.create') }}">
            @csrf
            <label>Dompet asal<select name="wallet_id" required><option value="">Pilih dompet</option>@foreach($wallets as $wallet)<option value="{{ $wallet->id }}" @selected($value('wallet_id', request('asal')) == $wallet->id)>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }} @if($wallet->account_number) · {{ $wallet->account_number }} @endif</option>@endforeach</select></label>
            <label>Dompet tujuan<select name="target_wallet_id" required><option value="">Pilih tujuan</option>@foreach($destinations as $wallet)<x-wallet-option :wallet="$wallet" :selected="$value('target_wallet_id') == $wallet->id" />@endforeach</select></label>
            <x-rupiah-input :bag="$bag" id="transfer-fee" name="fee" label="Biaya admin" :value="$value('fee', 0)" :minimum="0" />
            <x-rupiah-input :bag="$bag" id="transfer-amount" name="amount" label="Nominal" :value="$value('amount')" required />
            <label>Keterangan<input name="description" maxlength="200" value="{{ $value('description') }}" required></label>
            <button class="button primary" type="submit">Simpan transfer</button>
        </form>
    @endif
</section>
@endsection
