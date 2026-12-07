@extends('layouts.public')
@section('title', 'Cek status pendaftaran')
@section('content')
<x-public.page-head title="Cek status pendaftaran" parent="Penerimaan siswa baru" :parent-url="route('public.penerimaan')" intro="Gunakan kode dari bukti pendaftaran. Tidak perlu masuk atau memasukkan nama." />
<div class="wrap page-body"><form class="card admission-form" method="POST" action="{{ route('public.penerimaan.lookup') }}">
    @csrf
    <div><label for="f-code">Kode pribadi</label><input id="f-code" type="password" name="code" required maxlength="35" autocomplete="off" spellcheck="false" aria-describedby="kode-hint">
        <p id="kode-hint">Tempel kode dengan atau tanpa tanda hubung.</p></div>
    <div><button class="btn btn-primary" type="submit">Periksa status</button></div>
    @if($checked ?? false)
        @if($label)<section role="status"><h2>Status pendaftaran</h2><p>{{ $label }}</p></section>
        @else<p role="alert">Kode tidak ditemukan. Cocokkan dengan kode pada bukti pendaftaran.</p>@endif
    @endif
</form></div>
@endsection