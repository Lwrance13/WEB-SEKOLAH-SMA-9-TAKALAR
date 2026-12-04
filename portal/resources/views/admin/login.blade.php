@extends('layouts.admin')
@section('title', 'Masuk')
@section('guest', 'true')
@section('content')
<div class="login">
    <section class="login-visual">
        <img class="login-photo" src="{{ asset('admin/images/gerbang.jpg') }}" alt="">
        <div class="login-shade"></div>
        <div class="login-visual-copy">
            <img src="{{ asset('admin/images/logo.png') }}" width="110" alt="Logo SMA Negeri 9 Takalar">
            <span class="ribbon">Panel operator</span>
            <h2>Kelola pengumuman, berita, dan agenda sekolah.</h2>
            <ul class="login-points">
                <li><x-admin.icon name="file-pen-line" />Simpan sebagai draf sebelum terbit</li>
                <li><x-admin.icon name="send" />Terbitkan atau tarik kapan saja</li>
                <li><x-admin.icon name="smartphone" />Perubahan langsung tampil di situs</li>
            </ul>
        </div>
    </section>
    <main id="konten" class="login-main" tabindex="-1">
        <div class="login-box">
            <a class="back-link" href="{{ url('/') }}"><x-admin.icon name="arrow-left" />Kembali ke situs</a>
            <h1>Masuk operator</h1>
            <p class="muted">Gunakan akun yang disiapkan tim sekolah.</p>
            @include('admin.partials.feedback')
            <form method="POST" action="{{ route('admin.login.store') }}">
                @csrf
                <div class="field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email') }}"
                           @error('email') aria-invalid="true" aria-describedby="galat-email" @enderror>
                    @include('admin.partials.field-error', ['field' => 'email'])
                </div>
                <div class="field">
                    <label for="password">Kata sandi</label>
                    <div class="password-wrap">
                        <input id="password" name="password" type="password" required autocomplete="current-password"
                               @error('password') aria-invalid="true" aria-describedby="galat-password" @enderror>
                        <button class="reveal" type="button" data-reveal-password aria-label="Tampilkan kata sandi" aria-pressed="false" hidden><x-admin.icon name="eye" /></button>
                    </div>
                    @include('admin.partials.field-error', ['field' => 'password'])
                </div>
                <button class="btn btn-primary btn-block" type="submit"><x-admin.icon name="log-in" />Masuk</button>
            </form>
            <p class="login-help"><a class="text-link" href="{{ route('password.help') }}">Lupa kata sandi?</a></p>
        </div>
    </main>
</div>
@endsection
