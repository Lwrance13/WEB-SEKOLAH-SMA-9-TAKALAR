@extends('layouts.public')
@section('title', 'Formulir perlu dimuat ulang')
@section('content')
<section class="wrap notfound">
    <h1>Formulir perlu dimuat ulang</h1>
    <p>Permintaan tidak dapat diverifikasi. Buka kembali formulir sebelum mengirim ulang.</p>
    <a class="btn btn-primary" href="{{ route('public.home') }}">Kembali ke beranda</a>
</section>
@endsection