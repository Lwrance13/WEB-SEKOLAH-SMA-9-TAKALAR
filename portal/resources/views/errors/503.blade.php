@extends('layouts.public')
@section('title', 'Layanan belum tersedia')
@section('content')
<section class="wrap notfound">
    <h1>Layanan belum tersedia</h1>
    <p>Silakan coba lagi nanti. Informasi sekolah tetap bisa dibaca di halaman profil.</p>
    <a class="btn btn-primary" href="{{ route('public.profil') }}">Buka profil sekolah</a>
</section>
@endsection