@extends('layout', ['title'=>'Buku Kas Bulanan'])
@section('content')
<header class="page-heading"><div><h1>Buku Kas Bulanan Keluarga</h1><p class="muted">Telusuri mutasi dan cocokkan saldo untuk periode yang dipilih.</p></div><div class="actions">
    <form action="{{ route('ledger') }}" method="get" class="inline-form">
        <label class="visually-hidden" for="month">Bulan laporan</label><input id="month" name="bulan" type="month" value="{{ $report['month'] }}" required><button class="button" type="submit">Tampilkan</button>
    </form>
    <button class="button primary" type="button" data-open-dialog="report-preview"><x-icon name="download" :size="17" /> Ekspor PDF</button>
</div></header>
<div class="metrics">
    <x-metric label="Saldo Pembuka" :value="$report['opening']" icon="calendar" />
    <x-metric label="Pemasukan" :value="$report['income']" icon="income" tone="green" />
    <x-metric label="Pengeluaran" :value="$report['expense']" icon="expense" tone="rose" />
    <x-metric label="Saldo Penutup" :value="$report['running']" icon="wallet" />
</div>
<p class="info-line"><x-icon name="transfer" :size="17" /> Pokok transfer internal tidak mengubah total kas keluarga. Biaya admin dibebankan sekali pada dompet asal.</p>
<section class="panel">
    <header class="panel-heading"><span class="icon-tile mint"><x-icon name="book" /></span><h2>Mutasi periode</h2><a class="text-link" href="{{ route('transactions') }}" data-open-dialog="catat-kas" aria-haspopup="dialog">Tambah mutasi</a></header>
    @include('ledger-table',['rows'=>$report['rows'],'actions'=>true])
</section>
<dialog id="report-preview" aria-labelledby="preview-title">
    <div class="dialog-body">
        <div class="split"><h2 id="preview-title">Pratinjau Laporan Keuangan Keluarga</h2><span class="chip mint">{{ $report['month'] }}</span></div>
        <div class="report-summary"><span>Saldo pembuka <x-amount :value="$report['opening']" /></span><span>Saldo penutup <x-amount :value="$report['running']" /></span></div>
        @include('ledger-table', ['rows'=>$report['rows'], 'actions'=>false])
        <div class="actions dialog-actions">
            <form method="dialog"><button class="button" autofocus>Tutup</button></form>
            <a class="button primary" href="{{ route('ledger.pdf',['bulan'=>$report['month']]) }}"><x-icon name="download" :size="17" /> Unduh PDF</a>
        </div>
    </div>
</dialog>
@endsection
