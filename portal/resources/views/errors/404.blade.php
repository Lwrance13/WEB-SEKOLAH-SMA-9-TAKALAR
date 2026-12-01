@extends('layouts.public')
@section('title', 'Halaman tidak ditemukan')
@section('content')
<section class="wrap notfound"><span class="code" aria-hidden="true">404</span><h1>Halaman tidak ditemukan</h1>
    <p>Halaman tidak tersedia atau kontennya belum dipublikasikan.</p>
    <div class="actions"><a class="btn btn-primary" href="{{ route('public.home') }}">Ke beranda</a><a class="btn btn-secondary" href="{{ route('public.pengumuman') }}">Lihat pengumuman</a></div>
</section>
@endsection
