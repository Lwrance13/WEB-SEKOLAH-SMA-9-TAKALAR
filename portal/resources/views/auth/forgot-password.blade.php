@extends('layouts.admin')
@section('title', 'Lupa kata sandi')
@section('guest', 'true')
@section('content')
<div class="login">
    <section class="login-visual">
        <img class="login-photo" src="{{ asset('admin/images/gerbang.jpg') }}" alt="">
        <div class="login-shade"></div>
        <div class="login-visual-copy">
            <img src="{{ asset('admin/images/logo.png') }}" width="110" alt="Logo SMA Negeri 9 Takalar">
            <span class="ribbon">Bantuan akun</span>
            <h2>Kata sandi diatur ulang oleh operator sekolah.</h2>
        </div>
    </section>
    <main id="konten" class="login-main" tabindex="-1">
        <div class="login-box">
            <a class="back-link" href="{{ url('/') }}"><x-admin.icon name="arrow-left" />Kembali ke situs</a>
            <h1>Lupa kata sandi?</h1>
            <p class="muted">Akun guru dan operator dibuat oleh sekolah, jadi kata sandi tidak dikirim lewat email.</p>
            <ol class="help-steps">
                <li>Hubungi operator penyiapan yang ditunjuk sekolah dan sebutkan email akun Anda.</li>
                <li>Operator membuka <b>Akun pengguna</b>, memilih akun Anda, lalu <b>Atur ulang sandi</b>.</li>
                <li>Masuk dengan kata sandi baru yang diberikan operator secara langsung.</li>
            </ol>
            <p class="hint">Jika petugas penyiapan tidak dapat masuk, hubungi petugas penyiapan lain atau tim backend sekolah.</p>
            <div class="help-links">
                <a class="btn btn-secondary" href="{{ route('admin.login') }}">Masuk operator</a>
                <a class="btn btn-secondary" href="{{ route('teacher.login') }}">Masuk guru</a>
            </div>
        </div>
    </main>
</div>
@endsection
