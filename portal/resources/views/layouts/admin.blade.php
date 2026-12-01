<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>@view-transition { navigation: auto; }</style>
    <noscript><style>@view-transition { navigation: none; }</style></noscript>
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') | Panel operator SMA Negeri 9 Takalar</title>
    <link rel="stylesheet" href="{{ asset('admin/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('site/parallax.css') }}">
    <script defer src="{{ asset('admin/lucide.min.js') }}"></script>
    <script defer src="{{ asset('admin/admin.js') }}"></script>
    <script defer src="{{ asset('site/parallax.js') }}"></script>
</head>
<body>
    <a class="skip" href="#konten">Langsung ke isi</a>
    @if($adminPreview ?? false)
        @include('admin.partials.preview')
    @endif
    @hasSection('guest')
        @yield('content')
    @else
        <div class="admin">
            @include('admin.partials.sidebar')
            <main id="konten" class="admin-main" tabindex="-1">
                @include('admin.partials.feedback')
                @yield('content')
            </main>
        </div>
        <dialog id="hapus-dialog" class="dialog" aria-labelledby="hapus-judul" aria-describedby="hapus-isi">
            <span class="dialog-icon"><x-admin.icon name="trash-2" /></span>
            <h2 id="hapus-judul">Hapus konten ini?</h2>
            <p id="hapus-isi"><strong data-delete-title></strong> akan hilang dari panel dan situs publik. Tindakan ini tidak bisa dibatalkan.</p>
            <form method="POST" data-delete-form>
                @csrf
                @method('DELETE')
                <div class="dialog-actions">
                    <button class="btn btn-secondary" type="button" data-close-dialog autofocus>Batal</button>
                    <button class="btn btn-danger" type="submit">Hapus</button>
                </div>
            </form>
        </dialog>
    @endif
</body>
</html>
