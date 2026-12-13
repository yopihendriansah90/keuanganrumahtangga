@extends('layout', ['title' => 'Integrasi Telegram'])
@section('content')
<header class="page-heading">
    <div><h1>Telegram Keluarga</h1><p class="muted">Bot dan layanan AI milik keluarga Anda. Setiap anggota menautkan akunnya sendiri.</p></div>
    <span class="chip {{ $link ? 'mint' : 'neutral' }}">{{ $link ? 'Akun saya tertaut' : 'Akun saya belum tertaut' }}</span>
</header>
<div class="two-col integration-grid">
    <section class="panel">
        <h2>Bot keluarga</h2>
        <p class="muted">Satu bot khusus untuk rumah tangga ini.</p>
        <dl class="integration-status">
            <div><dt>Identitas bot</dt><dd>{{ $bot ? '@'.$bot->username : 'Belum disiapkan' }}</dd></div>
            <div><dt>Webhook</dt><dd>{{ ['active' => 'Aktif', 'pending' => 'Perlu penyambungan', 'disabled' => 'Dinonaktifkan'][$bot?->status] ?? 'Belum disiapkan' }}</dd></div>
            <div><dt>AI Groq</dt><dd>{{ ['missing' => 'Belum disiapkan', 'unchecked' => 'Kunci tersimpan, belum diuji', 'verified' => 'Kunci terverifikasi', 'failed' => 'Perlu diperiksa'][$integration?->ai_status ?? 'missing'] ?? 'Belum disiapkan' }}</dd></div>
        </dl>
        @if($bot?->last_error)<p class="notice" role="status">{{ $bot->last_error }}</p>@endif
        @if(auth()->user()->role === 'suami')
            <form method="post" action="{{ route('telegram.bot.save') }}" class="form-grid">
                @csrf
                <label for="bot-token">Token bot Telegram
                    <input id="bot-token" type="password" name="bot_token" autocomplete="new-password" maxlength="512" aria-describedby="bot-token-hint bot-token-error" @if($errors->has('bot_token')) aria-invalid="true" @endif @required(!$bot)>
                </label>
                <small id="bot-token-hint">Buat bot lewat <a class="text-link" href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer">BotFather</a>, lalu tempel token di sini. Kosongkan untuk mempertahankan token yang tersimpan. Identitas bot akan diverifikasi otomatis.</small>
                <small class="field-error" id="bot-token-error">{{ $errors->first('bot_token') }}</small>
                <button class="button primary" type="submit">{{ $bot ? 'Hubungkan / perbarui bot' : 'Hubungkan bot keluarga' }}</button>
            </form>
            <p class="muted integration-note">Mengganti bot membatalkan pairing seluruh anggota. Memperbarui token bot yang sama mempertahankan pairing dan membatalkan draf lama.</p>
            @if($bot && $bot->status !== 'disabled')
                <form method="post" action="{{ route('telegram.bot.disable') }}" data-confirm="Nonaktifkan bot keluarga? Pairing dan draf seluruh anggota akan dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="button danger" type="submit">Nonaktifkan bot keluarga</button>
                </form>
            @endif
        @else
            <p class="info-line integration-note">Konfigurasi bot dan AI dikelola suami. Anda dapat melakukan pairing sendiri setelah bot aktif.</p>
        @endif
    </section>
    <section class="panel">
        <h2>Pairing akun saya</h2>
        @if($link)
            <p>Akun Telegram Anda sudah tertaut ke bot keluarga. Gunakan <strong>/menu</strong> untuk memilih kegiatan.</p>
            <form method="post" action="{{ route('telegram.disconnect') }}" data-confirm="Putuskan pairing akun Anda? Draf Anda dibatalkan; pairing anggota lain tetap aktif.">
                @csrf <button class="button danger" type="submit">Putuskan pairing saya</button>
            </form>
        @elseif($bot?->status === 'active')
            <p>Buat kode sekali pakai dari akun Anda, lalu kirim perintah di bawah ke <strong>{{ '@'.$bot->username }}</strong> dalam 10 menit.</p>
            @if(session('pair_code'))<p class="notice integration-code"><code>/tautkan {{ session('pair_code') }}</code></p>@endif
            <form method="post" action="{{ route('telegram.generate') }}">@csrf <button class="button primary" type="submit">Buat kode pairing saya</button></form>
        @else
            <p class="empty">Bot keluarga belum aktif. {{ auth()->user()->role === 'suami' ? 'Hubungkan bot keluarga terlebih dahulu.' : 'Minta suami menyiapkan bot pada pengaturan tenant.' }}</p>
        @endif
        @if($bot && $bot->status === 'active')<p class="integration-note"><a class="button" href="https://t.me/{{ $bot->username }}" target="_blank" rel="noopener noreferrer">Buka bot keluarga</a></p>@endif
        <p class="muted integration-note">Kode hanya berlaku untuk akun Anda dan bot keluarga ini. Gunakan akun Telegram pribadi masing-masing.</p>
    </section>
</div>
@if(auth()->user()->role === 'suami')
<section class="panel form-narrow">
    <h2>AI milik keluarga</h2>
    <p class="muted">Kunci Groq digunakan hanya untuk chat dan foto nota keluarga ini. Menu bertahap tetap bisa dipakai tanpa AI.</p>
    <form method="post" action="{{ route('telegram.ai.save') }}" class="form-grid">
        @csrf @method('PUT')
        <label for="groq-key">Kunci API Groq
            <input id="groq-key" type="password" name="groq_key" autocomplete="new-password" maxlength="512" aria-describedby="groq-key-hint groq-key-error" @if($errors->has('groq_key')) aria-invalid="true" @endif @required(!$integration?->groq_key)>
        </label>
        <small id="groq-key-hint">Masukkan kunci dari akun Groq keluarga. Kunci disimpan terenkripsi dan tidak ditampilkan kembali. Kosongkan untuk mempertahankan kunci.</small>
        <small class="field-error" id="groq-key-error">{{ $errors->first('groq_key') }}</small>
        <button class="button primary" type="submit">Simpan kunci AI</button>
    </form>
    @if($integration?->groq_key)
        <form class="integration-note" method="post" action="{{ route('telegram.ai.test') }}">@csrf <button class="button" type="submit">Uji koneksi AI</button></form>
    @endif
</section>
@endif
<section class="panel integration-note">
    <h2>Kegiatan yang bisa dilakukan</h2>
    <p>Catat pemasukan/pengeluaran, transfer dan biaya, setor/tarik tabungan, kelola dompet/kategori/target, batalkan transaksi, lihat saldo dan riwayat, atau minta laporan PDF.</p>
    <p class="muted">Kirim satu kegiatan per pesan, misalnya “beli makan 50rb” atau “transfer 500rb dari BCA ke tunai, biaya 2.500”. Untuk foto nota, kirim foto yang terbaca. Bot menampilkan draf dan meminta konfirmasi sebelum menyimpan.</p>
</section>
@endsection
