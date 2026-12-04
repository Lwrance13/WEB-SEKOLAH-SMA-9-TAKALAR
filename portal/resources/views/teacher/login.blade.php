@extends('layouts.teacher')
@section('title', 'Masuk guru')
@section('guest', 'true')
@section('content')
<div class="login">
    <section class="login-visual">
        <img class="login-photo" src="{{ asset('admin/images/gerbang.jpg') }}" alt="">
        <div class="login-shade"></div>
        <div class="login-visual-copy"><span class="ribbon">Kehadiran siswa</span><h2>Setiap pertemuan tercatat.</h2><ul class="login-points"><li><x-admin.icon name="clipboard-check" />Catat kehadiran per mata pelajaran</li><li><x-admin.icon name="history" />Koreksi dengan alasan yang jelas</li><li><x-admin.icon name="chart-column" />Pantau rekap harian dan bulanan</li></ul></div>
    </section>
    <main id="konten" class="login-main" tabindex="-1"><div class="login-box">
        <a class="back-link" href="{{ route('public.home') }}"><x-admin.icon name="arrow-left" />Kembali ke situs</a>
        <h1>Masuk guru</h1><p class="muted">Gunakan akun masing-masing yang disiapkan operator. Tidak ada pendaftaran akun publik.</p>
        @include('admin.partials.feedback')
        <form method="POST" action="{{ route('teacher.login.store') }}">
            @csrf
            <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="galat-email" @enderror>@include('admin.partials.field-error', ['field' => 'email'])</div>
            <div class="field"><label for="password">Kata sandi</label><div class="password-wrap"><input id="password" name="password" type="password" autocomplete="current-password" required><button class="reveal" type="button" data-reveal-password aria-label="Tampilkan kata sandi" aria-pressed="false" hidden><x-admin.icon name="eye" /></button></div></div>
            <button class="btn btn-primary btn-block" type="submit">Masuk</button>
        </form>
        <p class="login-help"><a class="text-link" href="{{ route('password.help') }}">Lupa kata sandi?</a></p>
    </div></main>
</div>
@endsection
