@extends('layouts.admin')
@section('title', 'Ubah siswa | '.$class->name)
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.kelas.index') }}">Data kelas</a><span aria-hidden="true">/</span><a href="{{ route('admin.kelas.show', $class->id) }}">{{ $class->name }}</a><span aria-hidden="true">/</span><span aria-current="page">Ubah siswa</span></nav>
<div class="admin-head">
    <div><h1>{{ $student->name }}</h1><p>Siswa {{ $class->name }}</p></div>
</div>
<div class="form-grid">
    <form id="form-siswa" class="panel" method="POST" action="{{ route('admin.kelas.students.update', [$class->id, $membership]) }}">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="f-name">Nama siswa <span class="req">Wajib</span></label>
            <input id="f-name" name="name" type="text" required maxlength="255" autocomplete="off" value="{{ old('name', $student->name) }}"
                   @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
            @include('admin.partials.field-error', ['field' => 'name'])
        </div>
        <div class="field">
            <label for="f-nis">NIS <span class="req">Opsional</span></label>
            <input id="f-nis" name="nis" type="text" inputmode="numeric" maxlength="20" autocomplete="off" value="{{ old('nis', $student->nis) }}"
                   aria-describedby="petunjuk-nis @error('nis') galat-nis @enderror" @error('nis') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-nis">Tidak boleh sama dengan NIS siswa lain.</p>
            @include('admin.partials.field-error', ['field' => 'nis'])
        </div>
    </form>
    <aside class="panel publication-panel">
        <h2>Simpan perubahan</h2>
        <p>Nama baru langsung tampil di daftar hadir dan rekap guru, termasuk rekap lama.</p>
        <div class="side-actions">
            <button class="btn btn-primary" type="submit" form="form-siswa"><x-admin.icon name="save" />Simpan perubahan</button>
            <a class="btn btn-secondary" href="{{ route('admin.kelas.show', $class->id) }}">Batal</a>
        </div>
        <div class="danger-zone">
            <h2>Hapus siswa</h2>
            @if($student->has_attendance)
                <p class="hint">Siswa ini sudah punya riwayat absensi sehingga tidak bisa dihapus. Jika siswa pindah sekolah atau lulus, gunakan tombol <b>Keluarkan</b> di halaman kelas.</p>
            @else
                <p class="hint">Untuk siswa yang salah dimasukkan. Data siswa dihapus permanen dari semua kelas.</p>
                <form method="POST" action="{{ route('admin.kelas.students.purge', [$class->id, $membership]) }}" data-confirm="Hapus {{ $student->name }} secara permanen?">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger-ghost btn-block" type="submit"><x-admin.icon name="trash-2" />Hapus siswa</button>
                </form>
            @endif
        </div>
    </aside>
</div>
@endsection
