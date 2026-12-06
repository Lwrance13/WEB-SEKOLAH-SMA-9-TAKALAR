@extends('layouts.admin')
@section('title', 'Data kelas')
@section('content')
<div class="admin-head">
    <div><h1>Data kelas</h1><p>Kelas, siswa, dan guru pengampu. Guru hanya melihat kelas yang ditugaskan di sini.</p></div>
    <div class="head-actions">
        <a class="btn btn-secondary" href="{{ route('admin.kelas.subjects') }}"><x-admin.icon name="book-open" />Mata pelajaran <span class="pill">{{ $subjectCount }} aktif</span></a>
        <a class="btn btn-secondary" href="{{ route('admin.kelas.export') }}"><x-admin.icon name="download" />Unduh data kelas (Excel)</a>
        <a class="btn btn-primary" href="{{ route('admin.kelas.import') }}"><x-admin.icon name="file-spreadsheet" />Impor dari Excel</a>
    </div>
</div>
<div class="form-grid">
    <section aria-labelledby="judul-daftar-kelas">
        <h2 id="judul-daftar-kelas" class="sr-only">Daftar kelas</h2>
        @if($classes->isEmpty())
            <div class="empty-admin">
                <x-admin.icon name="school" />
                <h2>Belum ada kelas</h2>
                <p>Tambahkan kelas satu per satu, atau impor daftar siswa dari Excel. Kelas dibuat otomatis saat impor.</p>
                <a class="btn btn-primary" href="{{ route('admin.kelas.import') }}"><x-admin.icon name="file-spreadsheet" />Impor dari Excel</a>
            </div>
        @else
            <ul class="class-list">
                @foreach($classes as $class)
                    @php($names = ($teachers[$class->id] ?? collect())->pluck('name'))
                    <li>
                        <a class="class-row" href="{{ route('admin.kelas.show', $class->id) }}">
                            <span class="class-name">{{ $class->name }}</span>
                            <span class="class-meta">
                                <span><x-admin.icon name="users" />{{ $students[$class->id] ?? 0 }} siswa</span>
                                <span @class(['class-warn' => $names->isEmpty()])><x-admin.icon name="user-round" />{{ $names->isEmpty() ? 'Belum ada guru' : $names->join(', ') }}</span>
                            </span>
                            <x-admin.icon name="chevron-right" class="class-go" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    <aside class="panel publication-panel">
        <h2>Tambah kelas</h2>
        <form method="POST" action="{{ route('admin.kelas.store') }}">
            @csrf
            <div class="field">
                <label for="f-name">Nama kelas</label>
                <input id="f-name" name="name" type="text" required maxlength="100" placeholder="Contoh: X IPA 1" value="{{ old('name') }}"
                       @error('name') aria-invalid="true" aria-describedby="galat-name" @enderror>
                @include('admin.partials.field-error', ['field' => 'name'])
            </div>
            <div class="side-actions"><button class="btn btn-primary" type="submit"><x-admin.icon name="plus" />Tambah kelas</button></div>
        </form>
    </aside>
</div>
@endsection
