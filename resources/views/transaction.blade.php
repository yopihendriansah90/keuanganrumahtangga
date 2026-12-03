@extends('layout', ['title'=>$transfer ? 'Transfer' : 'Catat Kas'])
@section('content')
<header class="page-heading"><div><h1>{{ $transfer ? 'Transfer Antar Dompet' : 'Catat Kas' }}</h1><p class="muted">{{ $transfer ? 'Pindahkan saldo antar dompet dalam rumah tangga.' : 'Tambahkan pemasukan atau pengeluaran ke buku kas keluarga.' }}</p></div><a class="button" href="{{ $transfer ? route('transactions') : route('transactions',['jenis'=>'transfer']) }}">{{ $transfer ? 'Pemasukan / pengeluaran' : 'Transfer antar dompet' }}</a></header>
<section class="panel form-narrow">
@if($wallets->isEmpty() || (!$transfer && $categories->isEmpty()))
    <p class="empty">Siapkan dompet yang dapat Anda gunakan{{ $transfer ? '' : ' dan kategori transaksi' }}. <a class="text-link" href="{{ route('wallets') }}">Buka Dompet &amp; Rekening</a></p>
@else
    <form class="form-grid" method="post" action="{{ route($transfer ? 'transfers.create' : 'entries.create') }}">
        @csrf
        @unless($transfer)
            <label>Jenis<select name="kind" data-entry-kind><option value="expense" @selected(old('kind') === 'expense')>Pengeluaran</option><option value="income" @selected(old('kind') === 'income')>Pemasukan</option></select></label>
        @endunless
        <label>{{ $transfer ? 'Dompet asal' : 'Dompet' }}<select name="wallet_id" required><option value="">Pilih dompet</option>@foreach($wallets as $wallet)<option value="{{ $wallet->id }}" @selected(old('wallet_id',request('asal')) == $wallet->id)>{{ $wallet->name }} · {{ ucfirst($wallet->owner) }} @if($wallet->account_number) · {{ $wallet->account_number }} @endif</option>@endforeach</select></label>
        @if($transfer)
            <label>Dompet tujuan<select name="target_wallet_id" required><option value="">Pilih tujuan</option>@foreach($destinations as $wallet)<x-wallet-option :wallet="$wallet" field="target_wallet_id" />@endforeach</select></label>
            <label>Biaya admin (Rp)<input name="fee" type="number" min="0" value="{{ old('fee',0) }}"></label>
        @else
            <label>Kategori<select name="category_id" required data-entry-category><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" data-kind="{{ $category->kind }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
        @endif
        <label>Nominal (Rp)<input name="amount" type="number" min="1" inputmode="numeric" value="{{ old('amount') }}" required></label>
        <label>Keterangan<input name="description" maxlength="200" value="{{ old('description') }}" required></label>
        <button class="button primary" type="submit">{{ $transfer ? 'Simpan transfer' : 'Simpan catatan' }}</button>
    </form>
@endif
</section>
@endsection
