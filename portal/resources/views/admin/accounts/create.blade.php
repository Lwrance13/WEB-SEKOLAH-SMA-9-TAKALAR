@extends('layouts.admin')
@php($oldRoles = (array) old('roles', []))
@section('title', 'Tambah akun')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.akun.index') }}">Akun pengguna</a><span aria-hidden="true">/</span><span aria-current="page">Tambah</span></nav>
<div class="admin-head">
    <div><h1>Tambah akun</h1><p>Berikan kata sandi langsung kepada pemilik akun, jangan lewat grup.</p></div>
</div>
<div class="form-grid">
    <form id="form-akun" class="panel" method="POST" action="{{ route('admin.akun.store') }}">
        @csrf
        <div class="field">
            <label for="f-name">Nama lengkap <span class="req">Wajib</span></label>
            <input id="f-name" name="name" type="text" required maxlength="255" autocomplete="off" value="{{ old('name') }}"
                   @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
            @include('admin.partials.field-error', ['field' => 'name'])
        </div>
        <div class="field">
            <label for="f-email">Email <span class="req">Wajib</span></label>
            <input id="f-email" name="email" type="email" required maxlength="254" autocomplete="off" value="{{ old('email') }}"
                   aria-describedby="petunjuk-email @error('email') galat-email @enderror" @error('email') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-email">Dipakai untuk masuk. Tidak bisa sama dengan akun lain.</p>
            @include('admin.partials.field-error', ['field' => 'email'])
        </div>
        <div class="field">
            <label for="f-password">Kata sandi <span class="req">Wajib</span></label>
            <input id="f-password" name="password" type="password" required minlength="12" autocomplete="new-password"
                   aria-describedby="petunjuk-password @error('password') galat-password @enderror" @error('password') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-password">Minimal 12 karakter.</p>
            @include('admin.partials.field-error', ['field' => 'password'])
        </div>
        <div class="field">
            <label for="f-password_confirmation">Ulangi kata sandi <span class="req">Wajib</span></label>
            <input id="f-password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password">
        </div>
        <fieldset class="event-fields role-fields" @error('roles') aria-describedby="galat-roles" @enderror>
            <legend>Peran <span class="req">Pilih minimal satu</span></legend>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="operator" @checked(in_array('operator', $oldRoles, true))>
                <span><b>Operator publikasi</b><small>Mengelola konten dan isi situs publik, bukan akun atau data kelas.</small></span>
            </label>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="setup" @checked(in_array('setup', $oldRoles, true))>
                <span><b>Operator penyiapan</b><small>Mengelola akun, sandi, data kelas dan impor. Berikan hanya kepada petugas yang ditunjuk sekolah.</small></span>
            </label>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="teacher" @checked(in_array('teacher', $oldRoles, true))>
                <span><b>Guru</b><small>Masuk di /guru/login. Mengisi jadwal, absensi, dan rekap kelas yang ditugaskan.</small></span>
            </label>
            @include('admin.partials.field-error', ['field' => 'roles'])
        </fieldset>
    </form>
    <aside class="panel publication-panel">
        <h2>Sebelum menyimpan</h2>
        <p>Akun langsung bisa dipakai masuk setelah disimpan. Kata sandi tidak bisa dilihat lagi, jadi catat sebelum menyimpan.</p>
        <p class="hint">Guru baru melihat kelasnya setelah ditugaskan di menu <a class="text-link" href="{{ route('admin.kelas.index') }}">Data kelas</a>.</p>
        <div class="side-actions">
            <button class="btn btn-primary" type="submit" form="form-akun"><x-admin.icon name="user-plus" />Buat akun</button>
            <a class="btn btn-secondary" href="{{ route('admin.akun.index') }}">Batal</a>
        </div>
    </aside>
</div>
@endsection
