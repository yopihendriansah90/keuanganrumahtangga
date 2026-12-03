@extends('layout', ['title' => 'Catat Kas', 'standaloneCashEntry' => true])
@section('content')
<header class="page-heading">
    <div><h1>Catat Kas</h1><p class="muted">Tambahkan pemasukan atau pengeluaran ke buku kas keluarga.</p></div>
    <a class="button" href="{{ route('transactions', ['jenis' => 'transfer']) }}">Transfer antar dompet</a>
</header>
<section class="panel form-narrow">
    <x-cash-entry />
</section>
@endsection
