@extends('layout', ['title' => 'Ganti kata sandi'])
@section('content')
<section class="panel form-narrow">
    <h1>Ganti kata sandi</h1>
    @if(auth()->user()->must_change_password)<p class="muted">Ganti kata sandi awal untuk melanjutkan.</p>@endif
    <form class="form-grid" method="post" action="{{ route('password.save') }}">
        @csrf
        <label>Kata sandi sekarang<input type="password" name="current_password" autocomplete="current-password" required></label>
        <label>Kata sandi baru<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
        <label>Ulangi kata sandi baru<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
        <button class="button primary">Simpan kata sandi</button>
    </form>
    @if(auth()->user()->must_change_password)
        <form method="post" action="{{ route('logout') }}">@csrf<button class="text-button">Keluar</button></form>
    @endif
</section>
@endsection
