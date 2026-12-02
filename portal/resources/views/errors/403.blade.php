@extends('layouts.public')
@section('title', 'Akses ditolak')
@section('content')
<section class="wrap notfound">
    <h1>Akses ditolak</h1>
    <p>Akun Anda tidak memiliki izin untuk membuka halaman atau menjalankan tindakan ini.</p>
    <a class="btn btn-primary" href="{{ route('public.home') }}">Kembali ke beranda</a>
</section>
@endsection