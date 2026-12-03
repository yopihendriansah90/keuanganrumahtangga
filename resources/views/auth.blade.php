@extends('layout', ['title' => $register ? 'Daftar' : 'Masuk'])
@section('content')
<section class="auth-shell">
    <div class="auth-intro">
        <div class="brand"><span class="brand-mark"><x-icon name="wallet"/></span><strong>Harmoni Kas</strong></div>
        <h1>Kelola kas keluarga bersama.</h1>
        <p>Catat pemasukan, pengeluaran, dan tabungan impian dalam satu buku kas keluarga.</p>
    </div>
    <form method="post" action="{{ route($register ? 'register' : 'login') }}" class="auth-form">
        @csrf
        <h2>{{ $register ? 'Daftar rumah tangga' : 'Masuk ke Harmoni Kas' }}</h2>
        @if($register)
            <label>Nama rumah tangga<input name="household" value="{{ old('household') }}" autocomplete="organization" required></label>
            <label>Nama suami<input name="name" value="{{ old('name') }}" autocomplete="name" required></label>
        @endif
        <label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
        <label>Kata sandi<input type="password" name="password" autocomplete="{{ $register ? 'new-password' : 'current-password' }}" required @if($register) minlength="8" @endif></label>
        @if($register)<label>Ulangi kata sandi<input type="password" name="password_confirmation" autocomplete="new-password" required></label>@endif
        <button type="submit" class="button primary">{{ $register ? 'Daftar' : 'Masuk' }}</button>
        <a class="text-link" href="{{ route($register ? 'login' : 'register') }}">{{ $register ? 'Sudah punya akun? Masuk' : 'Daftar rumah tangga' }}</a>
    </form>
</section>
@endsection
