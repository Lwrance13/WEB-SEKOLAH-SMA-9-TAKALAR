@extends('layouts.public')
@section('title', 'Beranda')
@section('content')
<section class="hero">
    <div class="hero-media"><img src="{{ asset('admin/images/gerbang.jpg') }}" alt="Gerbang biru UPT SMAN 9 Takalar." fetchpriority="high"><div class="hero-fade"></div></div>
    <div class="wrap hero-inner"><div class="hero-copy"><span class="ribbon"><x-admin.icon name="school" />Selamat datang</span>
        <h1>SMA Negeri 9 <span>Takalar</span></h1><p>Pengumuman, berita, dan agenda sekolah untuk siswa, orang tua, dan calon murid.</p>
        <div class="actions"><a class="btn btn-gold" href="{{ route('public.pengumuman') }}">Lihat pengumuman<x-admin.icon name="arrow-right" /></a><a class="btn btn-light" href="{{ route('public.profil') }}">Profil sekolah</a></div>
    </div></div>
</section>
<nav class="wrap quick" aria-label="Akses cepat">
    @foreach([['pengumuman','megaphone','Pengumuman','Informasi resmi untuk siswa dan orang tua'],['agenda','calendar-days','Agenda','Kegiatan sekolah yang akan datang'],['berita','newspaper','Berita','Kabar kegiatan siswa dan guru'],['penerimaan','graduation-cap','Penerimaan siswa','Jadwal, syarat, dan alur pendaftaran']] as [$route, $icon, $label, $note])
        <a href="{{ route('public.'.$route) }}"><span class="icon-box"><x-admin.icon :name="$icon" /></span><span><b>{{ $label }}</b><small>{{ $note }}</small></span></a>
    @endforeach
</nav>
@include('public.partials.highlights')
<section class="wrap stats" aria-labelledby="judul-data">
    <div class="section-head"><div><h2 id="judul-data">Data sekolah</h2><p class="section-note">Siswa, guru, dan tenaga kependidikan. <x-public.demo /></p></div><a class="text-link" href="{{ route('public.profil') }}">Profil sekolah<x-admin.icon name="arrow-right" /></a></div>
    <div class="stat-grid">
        @foreach(config('site.stats') as $stat)
            <div class="stat {{ $loop->first ? 'stat-main' : '' }}"><span class="icon-box"><x-admin.icon :name="$stat['icon']" /></span><b class="{{ $stat['value'] === null ? 'stat-pending' : '' }}">{{ $stat['value'] ?? 'Menunggu data' }}</b><span class="stat-label">{{ $stat['label'] }}</span><small>{{ $stat['note'] }}</small></div>
        @endforeach
    </div>
</section>
<section class="news"><div class="wrap">
    <div class="section-head"><h2>Berita, kegiatan, dan organisasi</h2><a class="text-link" href="{{ route('public.berita') }}">Semua berita<x-admin.icon name="arrow-right" /></a></div>
    @if($beritaTerbaru->isNotEmpty())
        @php($lead = $beritaTerbaru->first())
        <div class="news-layout">
            <a class="story story-feature" href="{{ route('public.berita.show', $lead->slug) }}"><x-public.photo :item="$lead" /><span class="meta"><x-public.date :value="$lead->published_at" /><x-public.demo /></span><h3>{{ $lead->title }}</h3><p>{{ \Illuminate\Support\Str::limit($lead->body, 130) }}</p></a>
            <div class="story-stack">
                @foreach($beritaTerbaru->skip(1)->take(2) as $item)
                    <a class="story story-row" href="{{ route('public.berita.show', $item->slug) }}"><x-public.photo :item="$item" /><span><span class="meta"><x-public.date :value="$item->published_at" /></span><h3>{{ $item->title }}</h3></span></a>
                @endforeach
            </div>
        </div>
    @else
        <x-public.empty type="news" />
    @endif
</div></section>
<section class="wrap latest-news" aria-labelledby="judul-berita-terbaru">
    <div class="section-head"><h2 id="judul-berita-terbaru">Berita terbaru</h2><a class="text-link" href="{{ route('public.berita') }}">Semua berita<x-admin.icon name="arrow-right" /></a></div>
    @if($beritaTerbaru->isNotEmpty())
        <div class="latest-news-grid">@foreach($beritaTerbaru->take(2) as $item)
            <a class="story latest-card" href="{{ route('public.berita.show', $item->slug) }}"><span class="meta"><x-public.date :value="$item->published_at" /><x-public.demo /></span><h3>{{ $item->title }}<x-admin.icon name="arrow-right" /></h3><p>{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $item->body), 110) }}</p></a>
        @endforeach</div>
    @else
        <x-public.empty type="news" />
    @endif
</section>
<div class="wrap board">
    <section aria-labelledby="judul-pengumuman"><div class="section-head"><h2 id="judul-pengumuman">Pengumuman terbaru</h2><a class="text-link" href="{{ route('public.pengumuman') }}">Lihat semua<x-admin.icon name="arrow-right" /></a></div>
        @forelse($pengumumanTerbaru as $item) @include('public.partials.notice') @empty <x-public.empty type="announcement" /> @endforelse
    </section>
    <section class="agenda-side" aria-labelledby="judul-agenda"><div class="section-head"><h2 id="judul-agenda">Agenda terdekat</h2><a class="text-link" href="{{ route('public.agenda') }}">Semua<x-admin.icon name="arrow-right" /></a></div>
        @forelse($agendaTerdekat as $item) @include('public.partials.event') @empty <x-public.empty type="event" /> @endforelse
    </section>
</div>
<section class="wrap about">
    <img class="about-photo" src="{{ asset('site/images/gerbang-depan.jpg') }}" width="1280" height="960" loading="lazy" alt="Gerbang depan UPT SMAN 9 Takalar beratap biru dengan pagar biru putih di bawah langit cerah.">
    <div><h2>Tentang sekolah</h2><p>SMA Negeri 9 Takalar adalah sekolah menengah atas negeri di Kabupaten Takalar, Sulawesi Selatan. Selain belajar di kelas, siswa aktif dalam upacara, kepramukaan, dan pasukan pengibar bendera.</p>
        <dl class="facts"><div><dt>Jenjang</dt><dd>SMA</dd></div><div><dt>Status</dt><dd>Negeri</dd></div><div><dt>Lokasi</dt><dd>Takalar</dd></div></dl><a class="text-link" href="{{ route('public.profil') }}">Baca profil sekolah<x-admin.icon name="arrow-right" /></a>
    </div>
</section>
<section class="admission"><div class="wrap admission-inner"><div><h2>Penerimaan Siswa Baru</h2><p>Jadwal, persyaratan, dan alur pendaftaran diumumkan setelah ditetapkan sekolah.</p></div><a class="btn btn-gold" href="{{ route('public.penerimaan') }}">Informasi penerimaan<x-admin.icon name="arrow-right" /></a></div></section>
@endsection
