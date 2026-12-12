<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>@view-transition { navigation: auto; }</style>
    <noscript><style>@view-transition { navigation: none; }</style></noscript>
    <title>@yield('title') | {{ config('site.name') }}</title>
    <meta name="description" content="@yield('description', 'Informasi SMA Negeri 9 Takalar untuk siswa, orang tua, calon murid, dan masyarakat.')">
    @if($frontendPreview ?? false)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="preload" href="{{ asset('admin/font/PlusJakartaSans-normal-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('site/site.css') }}">
    <link rel="stylesheet" href="{{ asset('site/parallax.css') }}">
    <script defer src="{{ asset('admin/lucide.min.js') }}"></script>
    <script defer src="{{ asset('site/site.js') }}"></script>
    <script defer src="{{ asset('site/parallax.js') }}"></script>
</head>
<body>
    <a class="skip" href="#konten">Langsung ke isi</a>
    {{-- Mencari akun butuh database; saat database putus bar disembunyikan agar halaman tetap tampil. --}}
    @if(rescue(static fn () => auth('web')->user()?->can('manage-publications') === true, false, false))
        @php($operatorEdit = trim($__env->yieldContent('operator-edit')) ?: match (true) {
            request()->routeIs('public.home') => route('admin.situs.edit').'#beranda',
            request()->routeIs('public.profil') => route('admin.situs.edit').'#profil',
            request()->routeIs('public.kontak') => route('admin.situs.edit').'#kontak',
            request()->routeIs('public.penerimaan') => route('admin.situs.edit').'#penerimaan',
            request()->routeIs('public.pengumuman') => route('admin.publikasi.index', ['type' => 'announcement']),
            request()->routeIs('public.berita') => route('admin.publikasi.index', ['type' => 'news']),
            request()->routeIs('public.agenda') => route('admin.publikasi.index', ['type' => 'event']),
            default => null,
        })
        <div class="operator-bar"><div class="wrap operator-bar-inner">
            <span class="operator-bar-who"><x-admin.icon name="shield-check" />Mode operator</span>
            <span class="operator-bar-actions">
                @if($operatorEdit)<a class="operator-bar-edit" href="{{ $operatorEdit }}"><x-admin.icon name="square-pen" />Ubah halaman ini</a>@endif
                <a href="{{ route('admin.publikasi.index') }}"><x-admin.icon name="layout-dashboard" />Panel operator</a>
            </span>
        </div></div>
    @endif
    <div class="utility"><div class="wrap utility-inner">
        <span><x-admin.icon name="map-pin" />{{ config('site.region') }}</span>
        @if($frontendPreview ?? false)
            <span class="demo-note">Pratinjau Blade dengan data demo</span>
        @elseif(config('site.demo'))
            <span class="demo-note">Data demo</span>
        @endif
    </div></div>
    <header class="mast"><div class="wrap mast-inner">
        @include('public.partials.brand')
        <button class="menu-toggle" type="button" aria-controls="navigasi" aria-expanded="true" aria-label="Tutup menu" data-site-menu hidden><x-admin.icon name="menu" /></button>
        <nav id="navigasi" class="site-nav" aria-label="Navigasi utama">
            @foreach(['home' => 'Beranda', 'profil' => 'Profil', 'berita' => 'Berita', 'pengumuman' => 'Pengumuman', 'agenda' => 'Agenda', 'kontak' => 'Kontak', 'cari' => 'Cari'] as $name => $label)
                <a href="{{ route('public.'.$name) }}" @if(request()->routeIs('public.'.$name, 'public.'.$name.'.*')) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a class="nav-cta" href="{{ route('public.penerimaan') }}" @if(request()->routeIs('public.penerimaan')) aria-current="page" @endif>Penerimaan siswa</a>
        </nav>
    </div></header>
    <main id="konten" tabindex="-1">@yield('content')</main>
    <footer class="site-foot"><div class="wrap foot-grid">
        <div class="foot-brand">@include('public.partials.brand')<p>Informasi sekolah untuk siswa, orang tua, calon murid, dan masyarakat.</p></div>
        <nav aria-label="Jelajahi"><h2>Jelajahi</h2><a href="{{ route('public.profil') }}">Profil sekolah</a><a href="{{ route('public.berita') }}">Berita</a><a href="{{ route('public.pengumuman') }}">Pengumuman</a><a href="{{ route('public.agenda') }}">Agenda</a></nav>
        <nav aria-label="Layanan"><h2>Layanan</h2><a href="{{ route('public.penerimaan') }}">Penerimaan siswa baru</a><a href="{{ route('public.kontak') }}">Kontak sekolah</a><a href="{{ route('admin.login') }}">Masuk operator</a><a href="{{ route('teacher.login') }}">Masuk guru</a></nav>
        <div><h2>Alamat</h2><p>{{ config('site.address') ?? config('site.region') }}</p>@unless(config('site.address'))<p class="foot-note">Alamat lengkap menunggu konfirmasi sekolah.</p>@endunless</div>
    </div><div class="wrap foot-base"><span>&copy; {{ now('Asia/Makassar')->year }} {{ config('site.name') }}</span>
        @if($frontendPreview ?? false)<span>Pratinjau frontend. Belum terhubung ke MySQL.</span>@endif
    </div></footer>
</body>
</html>
