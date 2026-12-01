@extends('layouts.teacher')
@section('title', 'Backend absensi belum tersambung')
@section('content')
<section class="panel">
    <h1>Backend absensi belum tersambung</h1>
    <p>Permintaan belum diproses (HTTP 501). Tidak ada sesi login, data tersimpan, file ekspor, atau pesan yang dikirim.</p>
    <p>Pratinjau ini hanya menampilkan frontend Muh Yahya. Khaidir akan menyambungkan autentikasi, database, ekspor, dan layanan notifikasi.</p>
    <div class="attendance-actions"><a class="btn btn-primary" href="{{ route('teacher.dashboard') }}">Kembali ke jadwal demo</a><a class="btn btn-secondary" href="{{ route('teacher.report') }}">Lihat rekap demo</a></div>
</section>
@endsection
