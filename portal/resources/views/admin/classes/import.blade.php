@extends('layouts.admin')
@section('title', 'Impor dari Excel')
@php($result = session('import_result'))
@php($labels = [
    'class_new' => 'Kelas baru', 'student_new' => 'Siswa baru', 'student_moved' => 'Siswa pindah kelas', 'student_same' => 'Siswa sudah ada',
    'teacher_new' => 'Penugasan guru baru', 'teacher_same' => 'Penugasan sudah ada', 'subject_new' => 'Mapel baru', 'subject_same' => 'Mapel sudah ada',
])
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.kelas.index') }}">Data kelas</a><span aria-hidden="true">/</span><span aria-current="page">Impor dari Excel</span></nav>
<div class="admin-head">
    <div><h1>Impor dari Excel</h1><p>Masukkan siswa per kelas, penugasan guru, dan mapel sekaligus dari satu berkas.</p></div>
</div>
@if(is_array($result))
    <section class="panel import-result" aria-labelledby="judul-hasil">
        <h2 id="judul-hasil">Hasil impor</h2>
        <dl class="tally">
            @foreach($labels as $key => $label)
                @if(($result['counts'][$key] ?? 0) > 0)
                    <div><dt>{{ $label }}</dt><dd>{{ $result['counts'][$key] }}</dd></div>
                @endif
            @endforeach
        </dl>
        @foreach($result['skipped'] as $note)
            <p class="hint">{{ $note }}</p>
        @endforeach
        <a class="btn btn-secondary" href="{{ route('admin.kelas.index') }}"><x-admin.icon name="school" />Lihat data kelas</a>
    </section>
@endif
<div class="form-grid">
    <form class="panel" method="POST" action="{{ route('admin.kelas.import.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="f-file">Berkas Excel atau CSV</label>
            <input id="f-file" name="file" type="file" required accept=".xlsx,.xls,.csv"
                   aria-describedby="petunjuk-file @error('file') galat-file @enderror" @error('file') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-file">.xlsx, .xls, atau .csv, maksimal 2 MB dan {{ \App\Attendance\SchoolDataImport::MAX_ROWS }} baris.</p>
            @error('file')<p class="error-text" id="galat-file">{{ count($errors->get('file')) }} masalah ditemukan. Lihat daftar di atas.</p>@enderror
        </div>
        <div class="field">
            <label for="f-start_date">Berlaku mulai</label>
            <input id="f-start_date" name="start_date" type="date" required value="{{ old('start_date', $today) }}" aria-describedby="petunjuk-start_date">
            <p class="hint" id="petunjuk-start_date">Tanggal siswa masuk kelas dan guru mulai mengajar. Untuk tahun ajaran baru, isi tanggal hari pertama sekolah.</p>
        </div>
        <button class="btn btn-primary" type="submit"><x-admin.icon name="upload" />Impor data</button>
    </form>
    <aside class="panel publication-panel">
        <h2>Format berkas</h2>
        <p>Baris pertama tiap lembar berisi judul kolom. Lembar dikenali dari judulnya:</p>
        <ul class="format-list">
            <li><b>Siswa</b><code>Nama siswa | Kelas | NIS</code></li>
            <li><b>Guru</b><code>Email guru | Kelas</code></li>
            <li><b>Mapel</b><code>Mata pelajaran</code></li>
        </ul>
        <p class="hint">Kelas yang belum ada dibuat otomatis. Data yang sudah ada tidak digandakan, jadi berkas yang sama aman diunggah ulang. Jika satu baris salah, tidak ada yang disimpan.</p>
        <p class="hint">Unduhan berisi data aktif hari ini (WITA), bukan riwayat absensi. Untuk impor ulang tanpa mengubah penempatan, pilih tanggal yang tertera pada nama berkas. Jika lebih dari {{ \App\Attendance\SchoolDataImport::MAX_ROWS }} baris, bagi berkas sebelum mengimpor.</p>
        <div class="side-actions">
            <a class="btn btn-secondary" href="{{ route('admin.kelas.export') }}"><x-admin.icon name="download" />Unduh data kelas (Excel)</a>
            <a class="btn btn-secondary" href="{{ route('admin.kelas.template') }}"><x-admin.icon name="download" />Unduh templat Excel</a>
        </div>
    </aside>
</div>
@endsection
