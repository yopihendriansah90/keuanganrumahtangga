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
        <form class="form-grid" method="post" action="{{ route('transfers.create') }}">
            @csrf
            <label>Dompet asal<select name="wallet_id" required><option value="">Pilih dompet</option>@foreach($wallets as $wallet)<option value="{{ $wallet->id }}" @selected(old('wallet_id', request('asal')) == $wallet->id)>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }} @if($wallet->account_number) · {{ $wallet->account_number }} @endif</option>@endforeach</select></label>
            <label>Dompet tujuan<select name="target_wallet_id" required><option value="">Pilih tujuan</option>@foreach($destinations as $wallet)<x-wallet-option :wallet="$wallet" field="target_wallet_id" />@endforeach</select></label>
            <label>Biaya admin (Rp)<input name="fee" type="number" min="0" value="{{ old('fee', 0) }}"></label>
            <label>Nominal (Rp)<input name="amount" type="number" min="1" inputmode="numeric" value="{{ old('amount') }}" required></label>
            <label>Keterangan<input name="description" maxlength="200" value="{{ old('description') }}" required></label>
            <button class="button primary" type="submit">Simpan transfer</button>
        </form>
    @endif
</section>
@endsection
