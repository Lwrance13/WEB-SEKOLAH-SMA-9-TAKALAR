@extends('layouts.admin')
@php($oldRoles = (array) old('roles', array_filter([$account->is_operator ? 'operator' : null, $isSetup ? 'setup' : null, $isTeacher ? 'teacher' : null])))
@php($self = $account->id === $operator->id)
@section('title', 'Ubah akun')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.akun.index') }}">Akun pengguna</a><span aria-hidden="true">/</span><span aria-current="page">Ubah</span></nav>
<div class="admin-head">
    <div><h1>Ubah akun</h1><p>{{ $account->name }} · <span class="email-cell">{{ $account->email }}</span></p></div>
</div>
<div class="form-grid">
    <form id="form-akun" class="panel" method="POST" action="{{ route('admin.akun.update', $account->id) }}">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="f-name">Nama lengkap <span class="req">Wajib</span></label>
            <input id="f-name" name="name" type="text" required maxlength="255" autocomplete="off" value="{{ old('name', $account->name) }}"
                   @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
            @include('admin.partials.field-error', ['field' => 'name'])
        </div>
        <div class="field">
            <label for="f-email">Email <span class="req">Wajib</span></label>
            <input id="f-email" name="email" type="email" required maxlength="254" autocomplete="off" value="{{ old('email', $account->email) }}"
                   aria-describedby="petunjuk-email @error('email') galat-email @enderror" @error('email') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-email">Setelah diubah, pemilik akun masuk dengan email baru.</p>
            @include('admin.partials.field-error', ['field' => 'email'])
        </div>
        <fieldset class="event-fields role-fields" @error('roles') aria-describedby="galat-roles" @enderror>
            <legend>Peran <span class="req">Pilih minimal satu</span></legend>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="operator" @checked(in_array('operator', $oldRoles, true))>
                <span><b>Operator publikasi</b><small>Mengelola konten dan isi situs publik.</small></span>
            </label>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="setup" @checked(in_array('setup', $oldRoles, true))>
                <span><b>Operator penyiapan</b><small>Mengelola akun, sandi, data kelas dan impor.@if($self) Anda tidak bisa mencabut izin penyiapan atau menambah peran pada akun sendiri.@endif</small></span>
            </label>
            <label class="role-option">
                <input type="checkbox" name="roles[]" value="teacher" @checked(in_array('teacher', $oldRoles, true))>
                <span><b>Guru</b><small>Mengisi absensi kelas yang ditugaskan. Jika dicabut, semua penugasan kelasnya diakhiri mulai hari ini.</small></span>
            </label>
            @include('admin.partials.field-error', ['field' => 'roles'])
        </fieldset>
    </form>
    <aside class="panel publication-panel">
        <h2>Simpan perubahan</h2>
        <p>Kata sandi tidak berubah. Untuk membuat kata sandi baru, pakai <a class="text-link" href="{{ route('admin.akun.password', $account->id) }}">Atur ulang sandi</a>.</p>
        <div class="side-actions">
            <button class="btn btn-primary" type="submit" form="form-akun"><x-admin.icon name="save" />Simpan perubahan</button>
            <a class="btn btn-secondary" href="{{ route('admin.akun.index') }}">Batal</a>
        </div>
        <div class="danger-zone">
            <h2>Hapus akun</h2>
            @if($self)
                <p class="hint">Anda tidak bisa menghapus akun yang sedang dipakai.</p>
            @elseif($history !== null)
                <p class="hint">Akun ini sudah punya {{ $history }}, jadi tidak bisa dihapus agar riwayatnya tetap utuh. Cabut perannya atau ganti kata sandinya agar tidak bisa dipakai masuk.</p>
            @else
                <p class="hint">Akun dan penugasan kelasnya dihapus permanen.</p>
                <form method="POST" action="{{ route('admin.akun.destroy', $account->id) }}" data-confirm="Hapus akun {{ $account->email }} secara permanen?">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger-ghost btn-block" type="submit"><x-admin.icon name="trash-2" />Hapus akun</button>
                </form>
            @endif
        </div>
    </aside>
</div>
@endsection
