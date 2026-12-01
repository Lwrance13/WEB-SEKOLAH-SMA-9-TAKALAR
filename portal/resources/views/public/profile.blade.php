@extends('layouts.public')
@section('title', 'Profil sekolah')
@section('content')
<x-public.page-head title="Profil sekolah" intro="Mengenal SMA Negeri 9 Takalar." />
<div class="wrap info-grid">
    <div class="info-main">
        <img class="wide-photo" src="{{ asset('site/images/gerbang-depan.jpg') }}" alt="Gerbang depan SMA Negeri 9 Takalar." width="1280" height="960">
        @foreach(['history' => 'Sejarah singkat', 'vision' => 'Visi', 'missions' => 'Misi', 'principal' => 'Kepala sekolah'] as $key => $title)
            <section><h2>{{ $title }}</h2>
                @if($key === 'missions' && config('site.missions'))
                    <ol class="mission-list">@foreach(config('site.missions') as $mission)<li>{{ $mission }}</li>@endforeach</ol>
                @elseif(config('site.'.$key))<p class="plain-text">{{ config('site.'.$key) }}</p>
                @else<x-public.pending>{{ $title }} menunggu konfirmasi dari pihak sekolah.</x-public.pending>@endif
            </section>
        @endforeach
    </div>
    <aside class="card"><h2>Identitas sekolah</h2><dl class="fact-list">
        @foreach(['Nama sekolah' => config('site.name'), 'Bentuk satuan' => 'UPT SMA Negeri', 'Status' => 'Negeri', 'Lokasi' => config('site.region'), 'NPSN' => config('site.npsn'), 'Akreditasi' => config('site.accreditation')] as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value ?? 'Menunggu konfirmasi' }}</dd></div>
        @endforeach
    </dl></aside>
</div>
@endsection
