@extends('layouts.teacher')
@section('title', 'Tambah jadwal')
@section('content')
<a class="back-link" href="{{ route('teacher.dashboard') }}"><x-admin.icon name="arrow-left" />Kembali ke jadwal</a>
<div class="admin-head"><div><h1>Tambah jadwal</h1><p>Pilih mapel dari operator dan atur waktu mengajar untuk kelas yang ditugaskan kepada Anda.</p></div></div>
@if($classes->isEmpty() || $subjects->isEmpty())
    <div class="empty-admin"><h2>Kelas atau mapel belum tersedia</h2><p>Hubungi operator untuk menyiapkan daftar mapel dan penugasan kelas sebelum menambah jadwal.</p></div>
@else
    <p class="attendance-note">Setelah backend tersambung, jadwal yang valid langsung aktif tanpa persetujuan operator. Bentrok waktu guru atau kelas harus ditolak server. Semua waktu menggunakan WITA.</p>
    <form class="panel schedule-form" method="POST" action="{{ route('teacher.schedule.store') }}" data-schedule-form>
        @csrf
        <div class="schedule-grid">
            @foreach(['class_id' => ['Kelas', $classes], 'subject_id' => ['Mata pelajaran', $subjects]] as $field => [$label, $options])
                <div class="field"><label for="{{ $field }}">{{ $label }} <span class="req">Wajib</span></label>
                    <select id="{{ $field }}" name="{{ $field }}" required @error($field) aria-invalid="true" aria-describedby="galat-{{ $field }}" @enderror>
                        <option value="">Pilih {{ strtolower($label) }}</option>
                        @foreach($options as $option)<option value="{{ $option->id }}" @selected((string) old($field) === (string) $option->id)>{{ $option->name }}</option>@endforeach
                    </select>
                    @include('admin.partials.field-error', ['field' => $field])
                </div>
            @endforeach
        </div>
        <p class="hint">Mapel belum ada? Hubungi operator. Form ini tidak membuat mapel atau penugasan kelas baru.</p>
        <div class="field"><label for="kind">Jenis jadwal</label><select id="kind" name="kind" required><option value="once" @selected(old('kind', 'once') === 'once')>Sekali pada tanggal tertentu</option><option value="weekly" @selected(old('kind') === 'weekly')>Mingguan berulang</option></select>@include('admin.partials.field-error', ['field' => 'kind'])</div>
        <div class="schedule-grid">
            @foreach(['start_time' => 'Jam mulai (WITA)', 'end_time' => 'Jam selesai (WITA)'] as $field => $label)
                <div class="field"><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="time" required value="{{ old($field) }}" @error($field) aria-invalid="true" aria-describedby="galat-{{ $field }}" @enderror>@include('admin.partials.field-error', ['field' => $field])</div>
            @endforeach
        </div>
        <div class="field"><label for="period">Jam pelajaran <span class="req">Wajib</span></label><input id="period" name="period" required maxlength="30" placeholder="Contoh: 1-2" value="{{ old('period') }}" @error('period') aria-invalid="true" aria-describedby="galat-period" @enderror>@include('admin.partials.field-error', ['field' => 'period'])<p class="hint">Label jam sesuai pembagian sekolah. Jam selesai harus setelah jam mulai pada hari yang sama.</p></div>
        <fieldset class="event-fields schedule-dates" data-schedule-kind="once">
            <legend>Pertemuan sekali</legend>
            <p class="hint">Isi bagian ini jika memilih jadwal sekali.</p>
            <div class="field"><label for="date">Tanggal pertemuan</label><input id="date" name="date" type="date" value="{{ old('date') }}" @error('date') aria-invalid="true" aria-describedby="galat-date" @enderror>@include('admin.partials.field-error', ['field' => 'date'])</div>
        </fieldset>
        <fieldset class="event-fields schedule-dates" data-schedule-kind="weekly">
            <legend>Pertemuan mingguan</legend>
            <p class="hint">Satu pertemuan setiap hari yang dipilih, mulai tanggal awal hingga tanggal akhir (termasuk keduanya). Tanggal akhir wajib; jadwal tidak berulang tanpa batas.</p>
            <div class="field"><label for="weekday">Hari mengajar</label><select id="weekday" name="weekday" @error('weekday') aria-invalid="true" aria-describedby="galat-weekday" @enderror><option value="">Pilih hari</option>@foreach([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $value => $label)<option value="{{ $value }}" @selected((string) old('weekday') === (string) $value)>{{ $label }}</option>@endforeach</select>@include('admin.partials.field-error', ['field' => 'weekday'])</div>
            <div class="schedule-grid">
                @foreach(['start_date' => 'Mulai berlaku', 'end_date' => 'Berakhir pada'] as $field => $label)
                    <div class="field"><label for="{{ $field }}">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="date" value="{{ old($field) }}" @error($field) aria-invalid="true" aria-describedby="galat-{{ $field }}" @enderror>@include('admin.partials.field-error', ['field' => $field])</div>
                @endforeach
            </div>
        </fieldset>
        <noscript><p class="attendance-note">Pilih jenis jadwal lalu isi bagian tanggal yang sesuai. Jika mengubah jenis, kosongkan tanggal/hari pada bagian yang tidak dipakai. Server harus memvalidasi ulang pilihan dan tanggal sebelum menyimpan.</p></noscript>
        <p class="error-text" role="alert" data-schedule-error hidden></p>
        <div class="attendance-actions"><button class="btn btn-primary" type="submit"><x-admin.icon name="save" />Simpan jadwal</button><a class="btn btn-secondary" href="{{ route('teacher.dashboard') }}">Batal</a></div>
        @if($teacherPreview ?? false)<p class="hint">Demo baca-saja: Simpan jadwal menghasilkan HTTP 501. Tidak ada pertemuan baru yang tersimpan atau diaktifkan.</p>@endif
    </form>
@endif
@endsection
