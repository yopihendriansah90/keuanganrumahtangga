@extends('layout')
@section('content')
<section class="hero">
    <div><p class="hero-period"><x-icon name="calendar" :size="16" /> {{ now()->translatedFormat('F Y') }}</p><h1>Selamat datang,<br>{{ auth()->user()->name }}.</h1><p>Pantau saldo, tabungan, dan transaksi rumah tangga Anda.</p></div>
    <div class="actions"><a class="button hero-primary" href="{{ route('transactions') }}" data-open-dialog="catat-kas" aria-haspopup="dialog"><x-icon name="plus" :size="17" /> Catat Kas</a><a class="button hero-secondary" href="{{ route('transactions', ['jenis'=>'transfer']) }}"><x-icon name="transfer" :size="17" /> Transfer</a></div>
</section>
<section class="metrics" aria-label="Ringkasan kas">
    <x-metric label="Total Kas Keluarga" :value="$wallets->sum('balance')" icon="wallet" note="Semua dompet keluarga" />
        <x-metric label="Pemasukan Bulan Ini" :value="$report['income']" icon="income" tone="green" />
        <x-metric label="Pengeluaran Bulan Ini" :value="$report['expense']" icon="expense" tone="rose" />
    <x-metric label="Tabungan Impian" :value="$goals->sum('balance')" icon="goal" tone="amber" />
</section>
<section class="dashboard-grid">
    <article class="panel">
        <header class="panel-heading"><span class="icon-tile mint"><x-icon name="wallet" /></span><h2>Dompet &amp; Rekening Pasangan</h2><a class="text-link" href="{{ route('wallets') }}">Kelola <x-icon name="arrow" :size="15" /></a></header>
        <p class="info-line"><x-icon name="lock" :size="16" /> Anda dapat mencatat pada dompet pribadi Anda dan dompet bersama.</p>
        <div class="wallet-columns">
            @foreach(['bersama','suami','istri'] as $owner)
                @php($group = $wallets->where('owner', $owner))
                <section class="wallet-group {{ $owner }}">
                    <h3>{{ ucfirst($owner) }}</h3>
                    @forelse($group as $wallet)
                        <div class="mini-wallet"><strong>{{ $wallet->name }}</strong><x-amount :value="$wallet->balance" /></div>
                    @empty
                        <p class="muted">Belum ada dompet.</p>
                    @endforelse
                    <div class="split group-total"><span>Subtotal</span><x-amount :value="$group->sum('balance')" /></div>
                </section>
            @endforeach
        </div>
    </article>
    <article class="panel">
        <header class="panel-heading"><span class="icon-tile amber"><x-icon name="goal" /></span><h2>Tabungan Impian</h2><a class="text-link" href="{{ route('goals') }}">Rincian <x-icon name="arrow" :size="15" /></a></header>
        @forelse($goals->take(3) as $goal)<x-goal-card :goal="$goal" />
        @empty<p class="empty">Belum ada target tabungan. <a href="{{ route('goals') }}" class="text-link">Buat target</a></p>@endforelse
    </article>
</section>
<section class="panel">
    <header class="panel-heading"><span class="icon-tile mint"><x-icon name="book" /></span><h2>Transaksi Terkini Buku Kas</h2><a class="text-link" href="{{ route('ledger') }}">Buka Buku Kas Bulanan <x-icon name="arrow" :size="15" /></a></header>
    @include('ledger-table', ['rows' => $report['rows']->reverse()->take(5), 'actions' => false, 'numbered' => false])
</section>
@endsection
