<aside class="preview-banner" aria-label="Pratinjau frontend">
    <p><strong>Pratinjau frontend Muh Yahya.</strong> Data contoh, tanpa login sungguhan atau database. Tombol kirim menampilkan HTTP 501; tidak ada data yang disimpan.</p>
    <nav aria-label="Contoh layar admin">
        <a href="{{ route('admin.login') }}">Login</a>
        <a href="{{ route('admin.login', ['scenario' => 'login-error']) }}">Login salah</a>
        <a href="{{ route('admin.publikasi.index') }}">Daftar konten</a>
        <a href="{{ route('admin.publikasi.create') }}">Tambah</a>
        <a href="{{ route('admin.publikasi.create', ['type' => 'event', 'scenario' => 'validation']) }}">Validasi agenda</a>
        <a href="{{ route('admin.publikasi.index', ['scenario' => 'empty']) }}">Daftar kosong</a>
        <a href="{{ route('admin.publikasi.index', ['scenario' => 'success']) }}">Contoh pesan sukses</a>
        <a href="{{ route('admin.publikasi.index', ['scenario' => 'error']) }}">Contoh pesan gagal</a>
    </nav>
</aside>
