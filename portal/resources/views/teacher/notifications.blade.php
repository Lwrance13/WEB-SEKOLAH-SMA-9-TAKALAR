@extends('layouts.teacher')
@section('title', 'Notifikasi orang tua')
@section('content')
<div class="admin-head"><div><h1>Notifikasi orang tua</h1><p>Tinjau pesan ketidakhadiran per pertemuan sebelum mengirim ke wali yang terverifikasi.</p></div></div>
@if($teacherPreview ?? false)
    <div class="attendance-note"><b>Pratinjau pesan saja.</b> Kanal WhatsApp/SMS/email belum ditetapkan. Tidak ada nomor orang tua atau layanan pengiriman terhubung. Tidak ada pesan yang dikirim.</div>
@endif
<div class="notification-list">
@forelse($notifications as $notification)
    <article class="panel">
        <h2>{{ $notification->student->name }} · {{ $notification->meeting->class_name }}</h2>
        <p>{{ $notification->meeting->subject }} · <x-public.date :value="$notification->meeting->date" /> · Jam {{ $notification->meeting->period }}</p>
        <p class="hint">Penerima: wali terverifikasi untuk siswa ini. Status pengiriman harus dikonfirmasi layanan backend.</p>
        <blockquote>Yth. orang tua/wali {{ $notification->student->name }}, kehadiran siswa pada pelajaran {{ $notification->meeting->subject }}, {{ $notification->meeting->date->format('d/m/Y') }} pukul {{ $notification->meeting->start }} WITA tercatat tidak hadir. Silakan menghubungi guru untuk konfirmasi.</blockquote>
        <p class="hint">Pesan tidak menyertakan alasan medis atau catatan pribadi.</p>
        <form method="POST" action="{{ route('teacher.notifications.send') }}">
            @csrf
            <input type="hidden" name="meeting_id" value="{{ $notification->meeting->id }}">
            <input type="hidden" name="student_id" value="{{ $notification->student->id }}">
            <input type="hidden" name="version" value="{{ $notification->meeting->version }}">
            <label class="check-line"><input type="checkbox" name="confirmed" value="1" required>Saya telah memeriksa kehadiran dan penerima pesan.</label>
            <button class="btn btn-secondary" type="submit"><x-admin.icon name="send" />{{ ($teacherPreview ?? false) ? 'Coba kirim (demo)' : 'Kirim notifikasi' }}</button>
        </form>
    </article>
@empty
    <div class="empty-admin"><h2>Tidak ada pesan untuk ditinjau</h2><p>Pesan hanya disiapkan dari pertemuan yang sudah dicatat dan siswa yang tidak hadir.</p></div>
@endforelse
</div>
@endsection
