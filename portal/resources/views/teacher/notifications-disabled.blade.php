@extends('layouts.teacher')
@section('title', 'Pratinjau notifikasi orang tua')
@section('content')
<h1>Pratinjau notifikasi orang tua</h1>
<p class="attendance-note">{{ $disabled }}</p>
<p>Maksimal {{ $limit }} catatan ketidakhadiran terbaru dari pertemuan yang Anda ampu.</p>
<div class="notification-list">
    @forelse($notifications as $item)
        <article class="panel">
            <h2>{{ $item->student->name }} · {{ $item->meeting->class_name }}</h2>
            <p>{{ $item->meeting->subject }} · <x-public.date :value="$item->meeting->date" /> · Jam {{ $item->meeting->period }}</p>
            <blockquote>Yth. orang tua/wali {{ $item->student->name }}, kehadiran siswa pada pelajaran {{ $item->meeting->subject }}, {{ $item->meeting->date->format('d/m/Y') }} pukul {{ $item->meeting->start }} WITA tercatat tidak hadir. Silakan menghubungi guru untuk konfirmasi.</blockquote>
        </article>
    @empty
        <p>Tidak ada pesan untuk ditinjau.</p>
    @endforelse
</div>
@endsection