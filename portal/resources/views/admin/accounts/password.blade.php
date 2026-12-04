@extends('layouts.admin')
@section('title', 'Atur ulang kata sandi')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.akun.index') }}">Akun pengguna</a><span aria-hidden="true">/</span><span aria-current="page">Atur ulang kata sandi</span></nav>
<div class="admin-head">
    <div><h1>Atur ulang kata sandi</h1><p>{{ $account->name }} · <span class="email-cell">{{ $account->email }}</span></p></div>
</div>
<div class="form-grid">
    <form id="form-sandi" class="panel" method="POST" action="{{ route('admin.akun.password.update', $account->id) }}">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="f-password">Kata sandi baru <span class="req">Wajib</span></label>
            <input id="f-password" name="password" type="password" required minlength="12" autocomplete="new-password"
                   aria-describedby="petunjuk-password @error('password') galat-password @enderror" @error('password') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-password">Minimal 12 karakter.</p>
            @include('admin.partials.field-error', ['field' => 'password'])
        </div>
        <div class="field">
            <label for="f-password_confirmation">Ulangi kata sandi baru <span class="req">Wajib</span></label>
            <input id="f-password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password">
        </div>
    </form>
    <aside class="panel publication-panel">
        <h2>Setelah disimpan</h2>
        <p>Kata sandi lama langsung tidak berlaku. Jika akun ini sedang masuk di perangkat lain, perangkat itu akan diminta masuk ulang.</p>
        <p class="hint">Berikan kata sandi baru langsung kepada pemilik akun, jangan lewat grup.</p>
        <div class="side-actions">
            <button class="btn btn-primary" type="submit" form="form-sandi"><x-admin.icon name="key-round" />Simpan kata sandi</button>
            <a class="btn btn-secondary" href="{{ route('admin.akun.index') }}">Batal</a>
        </div>
    </aside>
</div>
@endsection
