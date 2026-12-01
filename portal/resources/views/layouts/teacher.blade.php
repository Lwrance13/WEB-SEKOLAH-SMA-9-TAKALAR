<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>@view-transition { navigation: auto; }</style>
    <noscript><style>@view-transition { navigation: none; }</style></noscript>
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') | Portal guru SMA Negeri 9 Takalar</title>
    <link rel="stylesheet" href="{{ asset('admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('guru/attendance.css') }}">
    <link rel="stylesheet" href="{{ asset('site/parallax.css') }}">
    <script defer src="{{ asset('admin/lucide.min.js') }}"></script>
    <script defer src="{{ asset('admin/admin.js') }}"></script>
    <script defer src="{{ asset('guru/attendance.js') }}"></script>
    <script defer src="{{ asset('site/parallax.js') }}"></script>
</head>
<body>
    <a class="skip" href="#konten">Langsung ke isi</a>
    @if($teacherPreview ?? false)
        <div class="preview-banner">
            <p><strong>Pratinjau absensi — data fiktif.</strong> Tidak ada login, penyimpanan, ekspor resmi, atau pengiriman pesan sungguhan. Jangan masukkan data siswa asli.</p>
            <nav aria-label="Pratinjau guru"><a href="{{ route('teacher.login') }}">Login guru</a><a href="{{ route('teacher.dashboard') }}">Buka demo guru</a><a href="{{ route('teacher.dashboard', ['scenario' => 'empty']) }}">Contoh kosong</a></nav>
        </div>
    @endif
    @hasSection('guest')
        @yield('content')
    @else
        <div class="admin">
            <aside class="sidebar">
                <div class="side-top">
                    <a class="side-brand" href="{{ route('teacher.dashboard') }}"><img src="{{ asset('admin/images/logo.png') }}" width="52" alt=""><span><b>Portal guru</b><small>SMA Negeri 9 Takalar</small></span></a>
                    <button class="menu-toggle" type="button" data-menu-toggle aria-controls="menu-guru" aria-expanded="true" aria-label="Tutup menu" hidden><x-admin.icon name="menu" /></button>
                </div>
                <div class="side-body" id="menu-guru">
                    <nav class="side-nav" aria-label="Menu guru">
                        @foreach(['dashboard' => ['Jadwal & absensi', 'clipboard-check'], 'schedule.create' => ['Tambah jadwal', 'calendar-plus'], 'classes' => ['Kelas & siswa', 'users'], 'report' => ['Rekap kehadiran', 'chart-column'], 'notifications' => ['Notifikasi orang tua', 'bell']] as $name => [$label, $icon])
                            <a href="{{ route('teacher.'.$name) }}" @if(request()->routeIs('teacher.'.$name) || ($name === 'dashboard' && request()->routeIs('teacher.attendance*'))) aria-current="page" @endif><x-admin.icon :name="$icon" />{{ $label }}</a>
                        @endforeach
                    </nav>
                    <div class="side-foot">
                        <div class="user"><span class="avatar"><x-admin.icon name="user-round" /></span><span><b>{{ $guru->name }}</b><small>{{ $guru->email }}</small></span></div>
                        <a class="side-link" href="{{ route('public.home') }}"><x-admin.icon name="external-link" />Situs publik</a>
                        <form method="POST" action="{{ route('teacher.logout') }}">@csrf<button class="side-link" type="submit"><x-admin.icon name="log-out" />Keluar</button></form>
                    </div>
                </div>
            </aside>
            <main id="konten" class="admin-main" tabindex="-1">
                @include('admin.partials.feedback')
                @yield('content')
            </main>
        </div>
    @endif
</body>
</html>
