@extends('layout', ['title'=>'Tabungan Impian'])
@section('content')
<header class="page-heading"><div><h1>Tabungan Impian Keluarga</h1><p class="muted">Kelola target dan alokasi dana dari dompet khusus.</p></div><a class="button primary" href="#target"><x-icon name="plus" :size="17" /> Buat Target</a></header>
<p class="info-line"><x-icon name="lock" :size="18" /> Dana tetap masuk total kas keluarga. Gunakan setoran atau penarikan untuk memindahkan dana dompet khusus.</p>
<div class="metrics goals-metrics">
    <x-metric label="Total Dana Terkumpul" :value="$goals->sum('balance')" icon="lock" />
    <x-metric label="Total Nominal Target" :value="$goals->sum('target')" icon="goal" tone="amber" />
</div>
<div class="two-col">
    @forelse($goals as $goal)
        <article class="panel">
            <x-goal-card :goal="$goal" />
            <p class="muted">{{ $goal->wallet_name }} · {{ ucfirst($goal->owner) }}</p>
            @php
                $canWithdraw = $goal->owner === 'bersama' || $goal->owner === auth()->user()->role;
                $moveId = 'mutasi-tabungan-'.$goal->id;
                $moveBag = $errors->getBag($moveId);
                $moveValue = fn ($field, $default = null) => $moveBag->any() ? old($field, $default) : $default;
            @endphp
            @if($wallets->isNotEmpty() || ($canWithdraw && $destinations->isNotEmpty()))
                <form class="form-grid" action="{{ route('goals.move',$goal->id) }}" method="post">@csrf
                    <label>Mutasi<select name="direction" data-goal-direction>@if($wallets->isNotEmpty())<option value="deposit" @selected($moveValue('direction') === 'deposit')>Setor dana</option>@endif @if($canWithdraw)<option value="withdraw" @selected($moveValue('direction') === 'withdraw')>Tarik dana</option>@endif</select></label>
                    <label>Dompet operasional<select name="wallet_id" required><option value="">Pilih dompet</option>@foreach($destinations as $wallet)<x-wallet-option :wallet="$wallet" :selected="$moveValue('wallet_id') == $wallet->id" :data-withdraw-only="$wallet->owner !== 'bersama' && $wallet->owner !== auth()->user()->role ? 'true' : 'false'" />@endforeach</select></label>
                    <x-rupiah-input :bag="$moveBag" :id="$moveId.'-amount'" name="amount" label="Nominal" :value="$moveValue('amount')" required />
                    <button class="button primary">Simpan mutasi</button>
                </form>
            @endif
        </article>
    @empty
        <p class="empty">Belum ada target. Siapkan dompet dengan saldo nol untuk memulai.</p>
    @endforelse
</div>
<div class="two-col">
    <section class="panel" id="target"><h2>Buat target</h2>
        @if($wallets->where('balance',0)->isEmpty())
            <p class="empty">Siapkan dompet pribadi Anda atau dompet bersama dengan saldo nol. <a class="text-link" href="{{ route('wallets') }}#tambah-dompet">Tambah dompet</a></p>
        @else
            @php
                $targetBag = $errors->getBag('buat-target');
                $targetValue = fn ($field, $default = null) => $targetBag->any() ? old($field, $default) : $default;
            @endphp
            <form method="post" action="{{ route('goals.create') }}" class="form-grid">@csrf
                <x-management-input :bag="$targetBag" dialog="buat-target" name="name" label="Nama target" :value="$targetValue('name')" maxlength="120" required />
                <x-rupiah-input :bag="$targetBag" id="buat-target-target" name="target" label="Nominal target" :value="$targetValue('target')" required />
                <label>Dompet khusus<select name="wallet_id" required><option value="">Pilih dompet</option>@foreach($wallets->where('balance',0) as $wallet)<x-wallet-option :wallet="$wallet" :selected="$targetValue('wallet_id') == $wallet->id" />@endforeach</select></label>
                <button class="button primary">Simpan target</button>
            </form>
        @endif
    </section>
    <section class="panel"><h2>Riwayat mutasi tabungan</h2>
        <ul class="member-list">@forelse($history as $entry)<li><span><strong>{{ $entry->description }}</strong><small>{{ $entry->reverses_id ? $entry->target_name.' → '.$entry->wallet_name : $entry->wallet_name.' → '.$entry->target_name }}</small><small>{{ \Illuminate\Support\Carbon::parse($entry->recorded_at)->format('d/m/Y H:i') }} WIB</small></span><x-amount :value="$entry->amount" /></li>@empty<li class="muted">Belum ada mutasi.</li>@endforelse</ul>
    </section>
</div>
@endsection
