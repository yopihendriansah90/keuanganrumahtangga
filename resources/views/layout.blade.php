<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Dashboard' }} · Harmoni Kas</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="{{ auth()->check() && !auth()->user()->must_change_password ? 'workspace' : 'guest' }}">
<a class="skip" href="#main">Lewati ke konten</a>
@auth
    @unless(auth()->user()->must_change_password)
        @php
            $account = auth()->user();
            $family = \Illuminate\Support\Facades\DB::table('households')->where('id', $account->household_id)->value('name');
            $familyBot = app(\App\Services\TenantIntegrations::class)->active($account);
              $linked = $familyBot?->status === 'active' && \Illuminate\Support\Facades\DB::table('telegram_links')->where('user_id', $account->id)->where('telegram_connection_id', $familyBot->id)->exists();
        @endphp
        <aside class="sidebar">
            <a href="{{ route('dashboard') }}" class="brand"><span class="brand-mark"><x-icon name="wallet" /></span><span><strong>Harmoni Kas</strong><small>Keuangan pasangan</small></span></a>
            <div class="family"><span class="avatar">{{ mb_strtoupper(mb_substr($family, 0, 2)) }}</span><span><strong>{{ $family }}</strong><small>Ruang kas bersama</small></span><span class="chip amber">Gratis</span></div>
            <nav aria-label="Navigasi utama">
                @foreach(['dashboard' => ['Dashboard','grid'], 'ledger' => ['Buku Kas Bulanan','book'], 'wallets' => ['Dompet & Rekening','wallet'], 'categories' => ['Kategori','tag'], 'goals' => ['Tabungan Impian','goal'], 'telegram' => ['Integrasi Telegram','bot'], 'profile' => ['Pengaturan Keluarga','users']] as $route => [$label, $icon])
                    <a href="{{ route($route) }}" @class(['nav-item','selected' => request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif><x-icon :name="$icon" :size="17" /> {{ $label }}</a>
                @endforeach
            </nav>
            <form class="sidebar-user" action="{{ route('logout') }}" method="post">@csrf
                <span class="avatar">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                <span><strong>{{ $account->name }}</strong><small>{{ ucfirst($account->role) }}</small></span>
                <button class="text-button" type="submit">Keluar</button>
            </form>
        </aside>
        <header class="topbar">
            <a href="{{ route('telegram') }}" class="chip {{ $linked ? 'mint' : 'neutral' }}"><x-icon name="telegram" :size="15" /> {{ $linked ? 'Telegram terhubung' : 'Hubungkan Telegram' }}</a>
            <span class="header-date"><x-icon name="calendar" :size="16" /> {{ now()->translatedFormat('F Y') }} · WIB</span>
            <a class="button primary top-action" href="{{ route('transactions') }}" @unless(($standaloneCashEntry ?? false) || request()->routeIs('password.form')) data-open-dialog="catat-kas" aria-haspopup="dialog" @endunless><x-icon name="plus" :size="17" /> Catat Transaksi</a>
        </header>
    @endunless
@endauth
<main id="main" class="main">
    @if(session('status'))
        <div hidden data-swal-notification data-type="{{ session('status_type', 'success') }}">{{ session('status') }}</div>
    @endif
    @foreach($errors->getBags() as $errorBag)
        @if($errorBag->any())
            <div hidden data-swal-validation><ul>
                @foreach($errorBag->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul></div>
        @endif
    @endforeach
    @yield('content')
</main>
<footer class="icon-attribution"><small>Ikon oleh <a href="https://fontawesome.com">Font Awesome</a>, berlisensi <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>.</small></footer>
@auth
    @unless(auth()->user()->must_change_password || ($standaloneCashEntry ?? false) || request()->routeIs('password.form'))
        <x-cash-entry modal />
    @endunless
@endauth
</body>
</html>
