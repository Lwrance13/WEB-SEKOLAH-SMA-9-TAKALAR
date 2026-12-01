@extends('layouts.teacher')
@section('title', 'Jadwal & absensi')
@section('content')
<div class="admin-head"><div><h1>Jadwal & absensi</h1><p>Catat kehadiran untuk setiap pertemuan, bukan satu kali untuk seluruh hari.</p></div><a class="btn btn-primary" href="{{ route('teacher.schedule.create') }}"><x-admin.icon name="plus" />Tambah jadwal</a></div>
<form class="filters" method="GET" action="{{ route('teacher.dashboard') }}">
    <div class="field"><label for="date">Tanggal (WITA)</label><input id="date" name="date" type="date" required value="{{ $date }}"></div>
    <div class="field"><label for="class_id">Kelas</label><select id="class_id" name="class_id"><option value="">Semua kelas yang diampu</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected((string) $class->id === $classId)>{{ $class->name }} — {{ $class->subject }}</option>@endforeach</select></div>
    <button class="btn btn-primary" type="submit">Tampilkan</button>
</form>
<div class="attendance-summary"><div><span>Pertemuan</span><b>{{ $meetings->count() }}</b></div><div><span>Tercatat</span><b>{{ $meetings->where('recorded', true)->count() }}</b></div><div><span>Belum dicatat</span><b>{{ $meetings->where('recorded', false)->count() }}</b></div></div>
<div class="meeting-list">
@forelse($meetings as $meeting)
    <article class="panel meeting">
        <div class="meeting-time"><b>{{ $meeting->start }}–{{ $meeting->end }}</b><span>WITA · Jam {{ $meeting->period }}</span></div>
        <div><h2>{{ $meeting->subject }} · {{ $meeting->class_name }}</h2><span class="badge {{ $meeting->recorded ? 'badge-published' : 'badge-draft' }}">{{ $meeting->recorded ? 'Tercatat' : 'Belum dicatat' }}</span></div>
        <a class="btn btn-secondary" href="{{ route('teacher.attendance', $meeting->id) }}">{{ $meeting->recorded ? 'Lihat / koreksi' : 'Isi absensi' }}<span class="sr-only"> {{ $meeting->subject }} {{ $meeting->class_name }} jam {{ $meeting->period }}</span><x-admin.icon name="arrow-right" /></a>
    </article>
@empty
    <div class="empty-admin"><x-admin.icon name="calendar-days" /><h2>Tidak ada pertemuan</h2><p>Pilih tanggal atau kelas lain. Hubungi operator jika jadwal belum tersedia.</p></div>
@endforelse
</div>
@endsection
