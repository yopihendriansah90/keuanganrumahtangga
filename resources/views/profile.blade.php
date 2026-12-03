@extends('layout', ['title'=>'Pengaturan Keluarga'])
@section('content')
<header class="page-heading"><div><h1>Pengaturan Keluarga</h1><p class="muted">{{ $household->name }}</p></div><span class="chip amber">Langganan Gratis</span></header>
<div class="two-col">
    <section class="panel"><h2>Anggota rumah tangga</h2>
        <ul class="member-list">@foreach($members as $member)<li><span class="avatar">{{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}</span><span><strong>{{ $member->name }}</strong><small>{{ $member->email }}</small></span><span class="chip {{ $member->role }}">{{ ucfirst($member->role) }}</span></li>@endforeach</ul>
        <a class="text-link" href="{{ route('password.form') }}">Ganti kata sandi</a>
    </section>
    @if(auth()->user()->role === 'suami' && !$members->contains('role', 'istri'))
        <section class="panel"><h2>Buat akun istri</h2>
            <form class="form-grid" method="post" action="{{ route('profile.wife') }}">@csrf
                <label>Nama<input name="name" value="{{ old('name') }}" required></label>
                <label>Email<input name="email" type="email" value="{{ old('email') }}" required></label>
                <label>Kata sandi awal<input name="password" type="password" minlength="8" autocomplete="new-password" required></label>
                <button class="button primary">Buat akun</button>
            </form>
        </section>
    @endif
</div>
@endsection
