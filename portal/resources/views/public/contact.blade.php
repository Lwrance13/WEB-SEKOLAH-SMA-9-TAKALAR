@extends('layouts.public')
@section('title', 'Kontak sekolah')
@section('content')
<x-public.page-head title="Kontak sekolah" intro="Hubungi SMA Negeri 9 Takalar melalui kanal resmi." />
<div class="wrap info-grid">
    <div class="contact-list">
        @foreach([['map-pin', 'Alamat', 'address'], ['phone', 'Telepon', 'phone'], ['mail', 'Surel', 'email'], ['clock', 'Jam layanan', 'office_hours']] as [$icon, $label, $key])
            <div class="contact-item"><span class="icon-box"><x-admin.icon :name="$icon" /></span><div><h2>{{ $label }}</h2><p>{{ config('site.'.$key) ?? ($key === 'address' ? config('site.region').'. Alamat lengkap menunggu konfirmasi.' : $label.' resmi menunggu konfirmasi sekolah.') }}</p></div></div>
        @endforeach
    </div>
    <figure class="photo-card"><img src="{{ asset('admin/images/gerbang.jpg') }}" alt="Gerbang biru UPT SMAN 9 Takalar." width="1200" height="900">
        <figcaption>@if(config('site.map_url'))<a class="text-link" href="{{ config('site.map_url') }}" rel="noopener noreferrer">Lihat peta sekolah<x-admin.icon name="external-link" /></a>@else Tautan peta akan ditambahkan setelah lokasi dikonfirmasi sekolah. @endif</figcaption>
    </figure>
</div>
@endsection
