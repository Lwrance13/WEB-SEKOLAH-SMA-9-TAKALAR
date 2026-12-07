@extends('layouts.admin')
@section('title', 'Pendaftaran siswa')
@section('content')
<div class="admin-head"><div><h1>Pendaftaran siswa</h1><p>{{ $applications->total() }} pendaftaran. Buka nama calon siswa untuk memeriksa formulir.</p></div></div>
@if($applications->isEmpty())
    <div class="empty-admin"><h2>Belum ada pendaftaran</h2><a class="text-link" href="{{ route('public.penerimaan.form') }}">Buka formulir calon siswa</a></div>
@else
    <ul class="class-list">@foreach($applications as $application)
        <li><a class="class-row" href="{{ route('admin.pendaftaran.show', $application->id) }}"><strong class="class-name">{{ $application->name }}</strong>
            <span class="class-meta">{{ $application->previous_school }} · {{ \App\Models\SchoolApplication::LABELS[$application->status] }}</span><x-admin.icon class="class-go" name="chevron-right" /></a></li>
    @endforeach</ul>
    {{ $applications->links('admin.partials.pagination') }}
@endif
@endsection