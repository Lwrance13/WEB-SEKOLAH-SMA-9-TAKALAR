@extends('layouts.public')
@section('title', 'Formulir pendaftaran')
@section('content')
<x-public.page-head title="Formulir pendaftaran" parent="Penerimaan siswa baru" :parent-url="route('public.penerimaan')" intro="Simulasi lokal. Isi ketiga kolom dengan data contoh; tidak perlu mengunggah dokumen." />
<div class="wrap page-body"><form class="card admission-form" method="POST" action="{{ route('public.penerimaan.store') }}">
    @csrf
    @foreach(['name' => ['Nama calon siswa', 'text', 100], 'previous_school' => ['Asal sekolah', 'text', 150], 'email' => ['Email kontak', 'email', 254]] as $key => [$label, $type, $max])
        <div><label for="f-{{ $key }}">{{ $label }}</label>
            <input id="f-{{ $key }}" name="{{ $key }}" type="{{ $type }}" maxlength="{{ $max }}" required value="{{ is_string(old($key)) ? old($key) : '' }}" @error($key) aria-invalid="true" aria-describedby="error-{{ $key }}" @enderror>
            @error($key)<p class="admission-error" id="error-{{ $key }}" role="alert">{{ $message }}</p>@enderror</div>
    @endforeach
    <p>Petugas memakai isian ini untuk memeriksa pendaftaran. Setelah dikirim, simpan kode untuk mengecek hasil; kode tidak dikirim lewat email.</p>
    <div><button class="btn btn-primary" type="submit">Kirim pendaftaran</button></div>
</form></div>
@endsection