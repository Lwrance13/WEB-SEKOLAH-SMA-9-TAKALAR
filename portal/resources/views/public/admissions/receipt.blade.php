@extends('layouts.public')
@section('title', 'Bukti pendaftaran')
@section('content')
<x-public.page-head title="Pendaftaran terkirim" parent="Penerimaan siswa baru" :parent-url="route('public.penerimaan')" intro="Formulir sudah tersimpan. Petugas belum memberikan keputusan." />
<div class="wrap page-body"><section class="card admission-form">
    <h2>Kode pribadi untuk cek status</h2>
    <code class="admission-code">{{ $code }}</code>
    <p>Salin dan simpan kode ini sebelum meninggalkan halaman. Kode hanya ditampilkan sekali. Siapa pun yang memegangnya bisa melihat status pendaftaran ini.</p>
    <div><a class="btn btn-primary" href="{{ route('public.penerimaan.status') }}">Cek status pendaftaran</a></div>
</section></div>
@endsection