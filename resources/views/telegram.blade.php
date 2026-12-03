@extends('layout', ['title'=>'Integrasi Telegram'])
@section('content')
<header class="page-heading"><div><h1>Integrasi Telegram</h1><p class="muted">Catat kas lewat chat privat dan tinjau draf sebelum menyimpan.</p></div><span class="chip {{ $link ? 'mint' : 'neutral' }}">{{ $link ? 'Terhubung' : 'Belum terhubung' }}</span></header>
<section class="panel form-narrow">
    @if($link)
        <h2>Akun Telegram Anda tertaut</h2>
        <p>Kirim pesan seperti “beli makan 50rb” atau foto nota belanja ke bot.</p>
        <form method="post" action="{{ route('telegram.disconnect') }}" data-confirm="Putuskan tautan Telegram? Draf yang belum dikonfirmasi akan dihapus.">@csrf<button class="button danger">Putuskan tautan</button></form>
    @else
        <h2>Tautkan akun</h2>
        <p>Buat kode sekali pakai, lalu kirim perintah di bawah melalui chat privat bot dalam 10 menit.</p>
        @if(session('pair_code'))<p class="notice"><code>/tautkan {{ session('pair_code') }}</code></p>@endif
        <form method="post" action="{{ route('telegram.generate') }}">@csrf<button class="button primary">Buat kode tautan</button></form>
    @endif
    @if(config('services.telegram.username'))<p><a class="text-link" href="https://t.me/{{ config('services.telegram.username') }}">Buka bot Telegram</a></p>@endif
</section>
@endsection
