@extends('layouts.admin')
@section('title', 'Backend belum tersambung')
@section('guest', 'true')
@section('content')
<main id="konten" class="preview-message" tabindex="-1">
    <h1>Backend belum tersambung</h1>
    <p>Ini pratinjau frontend, bukan aplikasi sekolah yang sudah terhubung ke database. Login dan penyimpanan perlu implementasi backend dari Khaidir.</p>
    <p><strong>Permintaan ini tidak menyimpan atau mengubah data.</strong> Khaidir perlu menghubungkan rute ke autentikasi dan MySQL.</p>
    <p><a class="text-link" href="{{ route('admin.publikasi.index') }}">Kembali ke pratinjau daftar</a></p>
</main>
@endsection
