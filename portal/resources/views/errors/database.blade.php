@extends('layouts.public')
@section('title', 'Situs sedang dalam pemeliharaan')
@section('content')
<section class="wrap notfound"><span class="code" aria-hidden="true">503</span><h1>Situs sedang dalam pemeliharaan</h1>
    <p>Berita, pengumuman, dan agenda belum bisa dimuat. Muat ulang halaman ini dalam beberapa menit.</p>
    <div class="actions"><a class="btn btn-primary" href="{{ url()->current() }}">Muat ulang halaman</a><a class="btn btn-secondary" href="{{ route('public.profil') }}">Buka profil sekolah</a></div>
</section>
@endsection
