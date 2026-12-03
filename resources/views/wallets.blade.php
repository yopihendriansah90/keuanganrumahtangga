@extends('layout', ['title' => 'Dompet & Rekening'])
@section('content')
<header class="page-heading">
    <div><h1>Dompet &amp; Rekening</h1></div>
    <button class="button primary" type="button" data-open-dialog="tambah-dompet"><x-icon name="plus" :size="17" /> Tambah Dompet</button>
</header>
<div class="metrics">
    <x-metric label="Total Kas Keluarga" :value="$wallets->sum('balance')" icon="wallet" />
    @foreach(['bersama' => 'mint', 'suami' => 'indigo', 'istri' => 'rose'] as $owner => $tone)
        <x-metric :label="'Dompet '.ucfirst($owner)" :value="$wallets->where('owner', $owner)->sum('balance')" icon="wallet" :tone="$tone" />
    @endforeach
</div>
<p class="info-line"><x-icon name="lock" :size="17" /> Dompet pribadi pasangan dapat dilihat dan menerima transfer. Mutasi dompet khusus tersedia di Tabungan Impian.</p>
<section class="panel" aria-labelledby="daftar-dompet">
    <h2 id="daftar-dompet">Daftar Dompet</h2>
    @if($wallets->isEmpty())
        <p class="empty management-empty">Belum ada dompet.</p>
    @else
        <div class="management-filters">
            <label>Cari nama dompet<input type="search" data-wallet-search></label>
            <label>Kepemilikan
                <select data-wallet-owner>
                    <option value="">Semua</option>
                    @foreach(['bersama', 'suami', 'istri'] as $owner)
                        <option value="{{ $owner }}">{{ ucfirst($owner) }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="daftar-dompet">
            <table class="wallet-table">
                <thead><tr>
                    <th scope="col">Nama dompet</th><th scope="col">Tipe</th><th scope="col">Bank / penyedia</th>
                    <th scope="col">Nomor akun</th><th scope="col">Kepemilikan</th><th scope="col" class="numeric">Saldo</th><th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                    @foreach($wallets as $wallet)
                        @php($editable = $wallet->owner === 'bersama' || $wallet->owner === auth()->user()->role)
                        <tr data-wallet-row data-wallet-name="{{ $wallet->name }}" data-wallet-owner-value="{{ $wallet->owner }}">
                            <th scope="row">{{ $wallet->name }}</th>
                            <td>{{ ['tunai' => 'Tunai', 'bank' => 'Bank', 'ewallet' => 'E-wallet'][$wallet->type] }}</td>
                            <td>{{ $wallet->institution ?? '—' }}</td>
                            <td>{{ $wallet->account_number ?? '—' }}</td>
                            <td><span class="chip {{ $wallet->owner }}">{{ ucfirst($wallet->owner) }}</span></td>
                            <td class="numeric"><x-amount :value="$wallet->balance" /></td>
                            <td><div class="management-row-actions">
                                @if($editable)
                                    <button class="button" type="button" aria-label="Edit dompet {{ $wallet->name }}" data-open-dialog="edit-dompet-{{ $wallet->id }}">Edit</button>
                                @endif
                                @if($wallet->goal_id)
                                    <a class="text-link" href="{{ route('goals') }}">Tabungan Impian</a>
                                @elseif($editable)
                                    <a class="text-link" href="{{ route('transactions', ['jenis' => 'transfer', 'asal' => $wallet->id]) }}">Transfer</a>
                                @else
                                    <span class="muted">Dapat menerima transfer</span>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div role="status"><p class="empty management-empty" data-wallet-no-results hidden>Dompet yang cocok tidak ditemukan.</p></div>
    @endif
</section>

@include('wallet-form', ['wallet' => null])
@foreach($wallets as $wallet)
    @if($wallet->owner === 'bersama' || $wallet->owner === auth()->user()->role)
        @include('wallet-form', ['wallet' => $wallet])
    @endif
@endforeach
@endsection
