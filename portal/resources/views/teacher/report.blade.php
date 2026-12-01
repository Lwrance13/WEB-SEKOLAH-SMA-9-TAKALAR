@extends('layouts.teacher')
@section('title', 'Rekap kehadiran')
@section('content')
<div class="admin-head"><div><h1>Rekap kehadiran</h1><p>Hitungan per siswa-pertemuan, bukan jumlah hari. Dua pelajaran pada hari yang sama dihitung terpisah.</p></div></div>
<form class="filters report-filters" method="GET" action="{{ route('teacher.report') }}">
    <div class="field"><label for="period">Periode</label><select id="period" name="period"><option value="day" @selected($filters['period'] === 'day')>Harian</option><option value="month" @selected($filters['period'] === 'month')>Bulanan</option></select></div>
    <div class="field"><label for="date">Tanggal untuk rekap harian</label><input id="date" name="date" type="date" value="{{ $filters['date'] }}" required></div>
    <div class="field"><label for="month">Bulan untuk rekap bulanan</label><input id="month" name="month" type="month" value="{{ $filters['month'] }}" required></div>
    <div class="field"><label for="class_id">Kelas</label><select id="class_id" name="class_id"><option value="">Semua kelas yang diampu</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected((string) $class->id === $filters['class_id'])>{{ $class->name }}</option>@endforeach</select></div>
    <button class="btn btn-primary" type="submit">Tampilkan rekap</button>
</form>
<div class="report-heading"><h2>{{ $filters['period'] === 'day' ? 'Harian: '.$filters['date'] : 'Bulanan: '.$filters['month'] }} · WITA</h2><p>{{ $meetings->count() }} pertemuan terjadwal; {{ $meetings->where('recorded', true)->count() }} sudah dicatat. Pertemuan mendatang tetap berlabel belum dicatat, bukan alpa.</p></div>
@if($rows->isNotEmpty() && $meetings->isNotEmpty())
    <div class="attendance-actions export-actions">
        <a class="btn btn-secondary" href="{{ route('teacher.export', ['format' => 'xlsx'] + $filters) }}"><x-admin.icon name="file-spreadsheet" />Ekspor Excel</a>
        <a class="btn btn-secondary" href="{{ route('teacher.export', ['format' => 'pdf'] + $filters) }}"><x-admin.icon name="file-text" />Ekspor PDF</a>
        <button class="btn btn-secondary" type="button" data-print-report hidden>Cetak pratinjau</button>
    </div>
    @if($teacherPreview ?? false)<p class="hint">Ekspor Excel/PDF belum tersambung. Cetak pratinjau hanya mencetak data fiktif yang terlihat, bukan laporan resmi.</p>@endif
    <div class="report-scroll" tabindex="0" role="region" aria-label="Tabel rekap kehadiran; gulir horizontal pada HP">
        <table class="attendance-table">
            <caption>Rekap siswa per pertemuan @if($teacherPreview ?? false)— DATA DEMO, BUKAN LAPORAN RESMI @endif</caption>
            <thead><tr><th scope="col">Siswa / kelas</th>@foreach(config('attendance.statuses') as $label)<th scope="col">{{ $label }}</th>@endforeach<th scope="col">Belum dicatat</th><th scope="col">Total pertemuan</th></tr></thead>
            <tbody>@foreach($rows as $row)<tr><th scope="row">{{ $row->student->name }}<small>{{ $row->class_name }}</small></th>@foreach($row->counts as $count)<td>{{ $count }}</td>@endforeach<td>{{ $row->unrecorded }}</td><td>{{ $row->total }}</td></tr>@endforeach</tbody>
        </table>
    </div>
@else
    <div class="empty-admin"><h2>Belum ada data untuk periode ini</h2><p>Pilih kelas atau periode lain. Data kosong tidak dianggap alpa.</p></div>
@endif
@endsection
