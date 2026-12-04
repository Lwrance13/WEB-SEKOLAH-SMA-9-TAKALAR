@extends('layouts.admin')
@section('title', 'Mata pelajaran')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.kelas.index') }}">Data kelas</a><span aria-hidden="true">/</span><span aria-current="page">Mata pelajaran</span></nav>
<div class="admin-head">
    <div><h1>Mata pelajaran</h1><p>Guru memilih mapel aktif saat membuat jadwal.</p></div>
</div>
<div class="form-grid">
    <section class="panel" aria-labelledby="judul-mapel">
        <h2 id="judul-mapel">Daftar mapel</h2>
        @if($subjects->isEmpty())
            <p class="hint">Belum ada mapel. Guru belum bisa membuat jadwal sampai ada minimal satu mapel aktif.</p>
        @else
            <ul class="roster">
                @foreach($subjects as $s)
                    <li @class(['is-off' => ! $s->is_active])>
                        <span class="roster-main"><b>{{ $s->name }}</b><small>{{ $s->is_active ? 'Aktif' : 'Nonaktif' }}</small></span>
                        <form method="POST" action="{{ route('admin.kelas.subjects.toggle', $s->id) }}">
                            @csrf @method('PATCH')
                            <button class="btn btn-secondary btn-sm" type="submit">{{ $s->is_active ? 'Nonaktifkan' : 'Aktifkan' }}<span class="sr-only"> {{ $s->name }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    <form class="panel" method="POST" action="{{ route('admin.kelas.subjects.store') }}">
        @csrf
        <h2>Tambah mapel</h2>
        <div class="field">
            <label for="f-name">Nama mapel</label>
            <input id="f-name" name="name" type="text" required maxlength="100" placeholder="Contoh: Matematika" value="{{ old('name') }}"
                   @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
            @include('admin.partials.field-error', ['field' => 'name'])
        </div>
        <button class="btn btn-primary btn-block" type="submit"><x-admin.icon name="plus" />Tambah mapel</button>
        <p class="hint">Banyak mapel sekaligus? Gunakan lembar Mapel di <a class="text-link" href="{{ route('admin.kelas.import') }}">impor Excel</a>.</p>
    </form>
</div>
@endsection
