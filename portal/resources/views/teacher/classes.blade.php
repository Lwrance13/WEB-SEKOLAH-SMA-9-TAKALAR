@extends('layouts.teacher')
@section('title', 'Kelas & siswa')
@section('content')
<div class="admin-head"><div><h1>Kelas & siswa</h1><p>Hanya kelas yang ditugaskan kepada Anda. Perubahan daftar siswa dikelola operator.</p></div></div>
<div class="class-grid">
@forelse($classes as $class)
    <section class="panel"><h2>{{ $class->name }} · {{ $class->subject }}</h2><p>{{ $students->where('class_id', $class->id)->count() }} siswa</p>
        <ol class="student-list">@foreach($students->where('class_id', $class->id) as $student)<li>{{ $student->name }}</li>@endforeach</ol>
        <a class="text-link" href="{{ route('teacher.dashboard', ['class_id' => $class->id]) }}">Lihat jadwal kelas<x-admin.icon name="arrow-right" /></a>
    </section>
@empty
    <div class="empty-admin"><h2>Belum ada kelas ditugaskan</h2><p>Hubungi operator untuk memeriksa penugasan mengajar Anda.</p></div>
@endforelse
</div>
@endsection
