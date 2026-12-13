<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>Buku Kas {{ $report['month'] }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#172e36} h1{font-size:23px;color:#0f766e;margin:0} h2{font-size:13px;margin-top:20px} table{width:100%;border-collapse:collapse} thead{display:table-header-group} th,td{padding:7px;border-bottom:1px solid #dbe5e8;text-align:left;vertical-align:top} th{background:#e5f3f0} .numeric{text-align:right} .summary{margin:20px 0;padding:10px;background:#e5f3f0} .muted,small{color:#48616a} .cancelled{text-decoration:line-through}
.amount{white-space:nowrap;font-variant-numeric:tabular-nums} small{display:block}
</style></head>
<body>
    <h1>Harmoni Kas</h1>
    <p>{{ $household->name }} · Buku Kas Bulanan Keluarga · {{ $report['month'] }} · WIB</p>
    <div class="summary">Saldo pembuka <x-amount :value="$report['opening']" /> &nbsp; · &nbsp; Pemasukan <x-amount :value="$report['income']" /> &nbsp; · &nbsp; Pengeluaran <x-amount :value="$report['expense']" /> &nbsp; · &nbsp; Saldo penutup <x-amount :value="$report['running']" /></div>
    <h2>Rincian Mutasi</h2>
    @include('ledger-table', ['rows'=>$report['rows'], 'actions'=>false])
</body></html>
