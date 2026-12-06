@extends('layouts.admin')
@section('title', $class->name.' | Data kelas')
@php($date = static fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y'))
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.kelas.index') }}">Data kelas</a><span aria-hidden="true">/</span><span aria-current="page">{{ $class->name }}</span></nav>
<div class="admin-head">
    <div><h1>{{ $class->name }}</h1><p>{{ $students->count() }} siswa · {{ $teachers->count() }} guru pengampu</p></div>
</div>
<div class="form-grid">
    <div class="stack">
        <section class="panel" aria-labelledby="judul-guru">
            <h2 id="judul-guru">Guru pengampu</h2>
            @if($teachers->isEmpty())
                <p class="hint">Belum ada guru. Kelas ini tidak muncul di halaman guru mana pun sampai ada guru yang ditugaskan.</p>
            @else
                <ul class="roster">
                    @foreach($teachers as $t)
                        <li>
                            <span class="roster-main"><b>{{ $t->name }}</b><small>{{ $t->email }}@if($t->start_date > $today) · mulai {{ $date($t->start_date) }}@endif</small></span>
                            <form method="POST" action="{{ route('admin.kelas.teachers.destroy', [$class->id, $t->id]) }}" data-confirm="Akhiri penugasan {{ $t->name }} di {{ $class->name }}? Guru tidak lagi melihat kelas ini, termasuk riwayat absensinya.">
                                @csrf @method('DELETE')
                                <button class="btn btn-danger-ghost btn-sm" type="submit">Akhiri<span class="sr-only"> penugasan {{ $t->name }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        <section class="panel" aria-labelledby="judul-siswa">
            <h2 id="judul-siswa">Siswa</h2>
            @if($students->isEmpty())
                <p class="hint">Belum ada siswa. Tambahkan di samping, atau impor banyak siswa sekaligus dari <a class="text-link" href="{{ route('admin.kelas.import') }}">Excel</a>.</p>
            @else
                <ol class="roster roster-numbered">
                    @foreach($students as $s)
                        <li>
                            <span class="roster-main"><b>{{ $s->name }}</b><small>{{ str_starts_with((string) $s->setup_key, 'NIS-') ? 'NIS '.substr($s->setup_key, 4) : 'Tanpa NIS' }}@if($s->start_date > $today) · mulai {{ $date($s->start_date) }}@endif</small></span>
                            <span class="roster-actions">
                                <a class="btn btn-secondary btn-sm" href="{{ route('admin.kelas.students.edit', [$class->id, $s->id]) }}">Ubah<span class="sr-only"> {{ $s->name }}</span></a>
                                <form method="POST" action="{{ route('admin.kelas.students.destroy', [$class->id, $s->id]) }}" data-confirm="Keluarkan {{ $s->name }} dari {{ $class->name }} mulai hari ini? Riwayat absensinya tetap tersimpan.">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-danger-ghost btn-sm" type="submit">Keluarkan<span class="sr-only"> {{ $s->name }}</span></button>
                                </form>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
    <div class="stack">
        <form class="panel" method="POST" action="{{ route('admin.kelas.teachers.store', $class->id) }}">
            @csrf
            <h2>Tugaskan guru</h2>
            @if($available->isEmpty())
                <p class="hint">{{ $teachers->isEmpty() ? 'Belum ada akun guru dengan izin absensi.' : 'Semua akun guru sudah ditugaskan di kelas ini.' }} Buat akun guru baru di <a class="text-link" href="{{ route('admin.akun.create') }}">Akun pengguna</a>.</p>
            @else
                <div class="field">
                    <label for="f-user_id">Guru</label>
                    <select id="f-user_id" name="user_id" required @error('user_id') aria-invalid="true" aria-describedby="galat-user_id" @enderror>
                        <option value="">Pilih guru</option>
                        @foreach($available as $u)
                            <option value="{{ $u->id }}" @selected((string) old('user_id') === (string) $u->id)>{{ $u->name }} ({{ $u->email }})</option>
                        @endforeach
                    </select>
                    @include('admin.partials.field-error', ['field' => 'user_id'])
                </div>
                <div class="field">
                    <label for="f-teacher_start">Berlaku mulai</label>
                    <input id="f-teacher_start" name="start_date" type="date" required value="{{ old('start_date', $today) }}" aria-describedby="petunjuk-teacher_start">
                    <p class="hint" id="petunjuk-teacher_start">Guru bisa mencatat absensi mulai tanggal ini.</p>
                </div>
                <button class="btn btn-primary btn-block" type="submit"><x-admin.icon name="user-check" />Tugaskan</button>
            @endif
        </form>
        <form class="panel" method="POST" action="{{ route('admin.kelas.students.store', $class->id) }}">
            @csrf
            <h2>Tambah siswa</h2>
            <div class="field">
                <label for="f-name">Nama siswa</label>
                <input id="f-name" name="name" type="text" required maxlength="255" autocomplete="off" value="{{ old('name') }}"
                       @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
                @include('admin.partials.field-error', ['field' => 'name'])
            </div>
            <div class="field">
                <label for="f-nis">NIS <span class="req">Opsional</span></label>
                <input id="f-nis" name="nis" type="text" inputmode="numeric" maxlength="20" autocomplete="off" value="{{ old('nis') }}" aria-describedby="petunjuk-nis">
                <p class="hint" id="petunjuk-nis">Dengan NIS, siswa yang dipindah kelas tetap dikenali sebagai orang yang sama.</p>
            </div>
            <div class="field">
                <label for="f-student_start">Berlaku mulai</label>
                <input id="f-student_start" name="start_date" type="date" required value="{{ old('start_date', $today) }}">
            </div>
            <button class="btn btn-primary btn-block" type="submit"><x-admin.icon name="user-plus" />Tambah siswa</button>
            <p class="hint">Banyak siswa sekaligus? Gunakan <a class="text-link" href="{{ route('admin.kelas.import') }}">impor Excel</a>.</p>
        </form>
        <section class="panel" aria-labelledby="judul-atur-kelas">
            <h2 id="judul-atur-kelas">Pengaturan kelas</h2>
            <form method="POST" action="{{ route('admin.kelas.update', $class->id) }}">
                @csrf @method('PATCH')
                <div class="field">
                    <label for="f-class_name">Nama kelas</label>
                    <input id="f-class_name" name="class_name" type="text" required maxlength="100" value="{{ old('class_name', $class->name) }}"
                           @error('class_name') aria-invalid="true" aria-describedby="galat-class_name" @enderror>
                    @include('admin.partials.field-error', ['field' => 'class_name'])
                </div>
                <button class="btn btn-secondary btn-block" type="submit"><x-admin.icon name="pencil" />Ganti nama</button>
            </form>
            <div class="danger-zone">
                <p class="hint">Kelas yang sudah punya jadwal atau absensi tidak bisa dihapus. Data induk siswa tetap tersimpan.</p>
                <form method="POST" action="{{ route('admin.kelas.destroy', $class->id) }}" data-confirm="Hapus kelas {{ $class->name }}? Keanggotaan siswa dan penugasan guru di kelas ini akan dihapus. Data induk siswa tetap tersimpan.">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger-ghost btn-block" type="submit"><x-admin.icon name="trash-2" />Hapus kelas</button>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
