# Frontend publik dan panel admin SMA Negeri 9 Takalar

**Penanggung jawab: Muh Yahya.** Implementasi Blade dari rancangan UI/UX Muh Arfan Maulana, sesuai [PRD](../PRD.md).

## Status dan batas pekerjaan

Sudah tersedia: Beranda, Profil, Kontak, Penerimaan Siswa Baru, daftar/detail Berita, Pengumuman dan Agenda, serta halaman 404. Beranda mempertahankan Sorotan vertikal, galeri kegiatan, grid dua berita terbaru, pengumuman, agenda, dan foto Tentang sekolah.

Panel admin mencakup login split, menu HP, daftar konten, filter jenis/status, pagination, form tambah/edit, pesan validasi/sukses/gagal, tombol terbit/tarik, konfirmasi hapus, dan form logout. Aset sekolah, font, dan ikon tersedia lokal tanpa CDN atau build npm.

**Ini paket frontend, bukan aplikasi Laravel lengkap.** Belum ada `artisan`, entry point produksi, controller, model, migration, login sungguhan, atau database. Pratinjau merender Blade asli memakai Laravel yang sudah tercantum di Composer, tetapi memakai fixture baca-saja. Tidak menggunakan `sessionStorage` untuk meniru penyimpanan.

- **Arfan (UI/UX):** tinjau konsistensi layar HP/laptop dengan desain.
- **Yahya (seluruh frontend):** miliki view publik/admin, layout/component, aset `public/site` dan `public/admin`, serta uji antarmuka.
- **Khaidir (backend/database):** integrasikan Blade ke aplikasi Laravel, lengkapi kontrak di bawah, autentikasi, CSRF, validasi, dan MySQL.
- **Syahlan (deployment):** pasang aplikasi lengkap setelah integrasi; jangan menerbitkan server atau fixture pratinjau.

## Menjalankan pratinjau di laptop Yahya

Prasyarat: PHP 8.2 atau versi yang didukung lockfile, Composer, dan ekstensi yang diminta Composer. MySQL tidak perlu berjalan untuk pratinjau ini.

Di terminal PowerShell, dari folder `portal`:

```powershell
composer install
php -S 127.0.0.1:8793 -t public tools\preview.php
```

Buka **http://127.0.0.1:8793/** untuk situs publik atau **http://127.0.0.1:8793/admin/login** untuk panel. Biarkan terminal terbuka; tekan `Ctrl+C` untuk berhenti. Tidak ada akun login pratinjau. Gunakan tautan **Daftar konten** di bilah kuning untuk membuka layar operator. Perintah lama dengan `tools\preview-admin.php` tetap bekerja.

Bilah kuning menyediakan contoh login salah, validasi agenda, daftar kosong, pesan sukses, dan pesan gagal. **Semua POST/PATCH/DELETE menjawab HTTP 501 “Backend belum tersambung”**, bukan sukses. Pesan sukses hanya contoh yang diberi label, bukan bukti data tersimpan. Semua GET admin sengaja terbuka untuk tinjauan lokal.

Renderer hanya melayani loopback, tidak membaca `.env` proyek, dan menyimpan cache Blade di direktori sementara sistem `sman9-admin-preview-*`. Jangan menyalin `tools/preview.php`, `tools/preview-admin.php`, `tools/public-routes.php`, fixture, atau view `preview-*` sebagai implementasi backend. Tambahkan `?scenario=empty` atau `?scenario=one` pada Beranda/daftar publik untuk menguji data kosong atau tunggal.

## Serah terima ke Khaidir

### Berkas yang diintegrasikan

1. Pertahankan `config/admin.php`, `config/site.php`, seluruh `resources/views`, `public/admin`, dan `public/site` ketika melengkapi kerangka Laravel di folder ini. Jangan menimpa file anggota lain tanpa menyamakan perubahan.
2. `config/admin.php` menyimpan label jenis, ikon, dan jalur publik. Navbar publik mengarah ke `/`; detail memakai `/pengumuman/{slug}`, `/berita/{slug}`, atau `/agenda/{slug}`.
3. Middleware `web` harus aktif: sesi, CSRF, old input, dan validation error bag. Semua rute pengelolaan dan logout memakai `auth`; login memakai `guest` serta pembatasan percobaan masuk. Arahkan tamu ke route `admin.login`.
4. Controller harus mengirim `$operator = $request->user()` pada seluruh halaman selain login. Jangan mengirim akun contoh dari fixture.
5. Jangan mengaktifkan `$adminPreview` atau `$frontendPreview` di aplikasi utama. Controller nyata tidak mengambil data dari `tools/fixtures`. `SITE_DEMO=true` hanya untuk lingkungan lokal/demo; di produksi gunakan data terkonfirmasi dan `SITE_DEMO=false`.

### Kontrak situs publik

Semua halaman publik memakai GET tanpa login:

| URL | Nama route | View dan data |
| --- | --- | --- |
| `/` | `public.home` | `public.home`: koleksi `$beritaTerbaru`, `$pengumumanTerbaru`, `$agendaTerdekat` |
| `/profil` | `public.profil` | `public.profile` |
| `/kontak` | `public.kontak` | `public.contact` |
| `/penerimaan` | `public.penerimaan` | `public.admissions` |
| `/berita` | `public.berita` | `public.publications.index`: `$type='news'`, `$daftar` |
| `/pengumuman` | `public.pengumuman` | View daftar yang sama: `$type='announcement'`, `$daftar` |
| `/agenda` | `public.agenda` | View daftar yang sama: `$type='event'`, `$daftar` |
| `/berita/{slug}` | `public.berita.show` | `public.publications.show`: `$item`, `$lainnya` |
| `/pengumuman/{slug}` | `public.pengumuman.show` | View detail yang sama |
| `/agenda/{slug}` | `public.agenda.show` | View detail yang sama |

`$daftar` adalah `LengthAwarePaginator`; `$lainnya` koleksi maksimal tiga item sejenis selain item aktif. Beranda menerima koleksi maksimal tiga per jenis; grid Berita terbaru memakai dua teratas. Kirim koleksi kosong bila tidak ada publikasi, jangan menggantinya dengan fixture.

**Kueri Khaidir:** filter `status=published` pada semua sumber publik termasuk detail dan artikel terkait. Berita/Pengumuman urut `published_at DESC, id DESC`. Agenda mendatang mulai hari ini di `Asia/Makassar`, urut `event_date ASC, id ASC`. Detail agenda lama yang masih terbit boleh dibuka; jangan munculkan dalam daftar agenda mendatang. Lookup detail memakai jenis + slug; gunakan `firstOrFail()` agar draf, jenis yang salah, dan konten terhapus mengembalikan HTTP 404 dengan view `errors/404.blade.php`. View menerima data yang sudah aman ditampilkan; jangan mengandalkan penyembunyian CSS atau JavaScript.

Properti publikasi sama dengan kontrak admin. `body` berupa teks biasa yang di-escape Blade, bukan HTML mentah. `photo` dan `alt` opsional untuk presentasi: `photo` berupa nama file lokal di `public/site/images`, bukan URL bebas. Tanpa foto, kartu menampilkan placeholder yang jelas. Kolom foto dan unggah media tidak diwajibkan skema MVP; Khaidir dapat memberi atribut presentasi tanpa mengubah skema.

`config/site.php` menampung informasi statis sekolah, angka data sekolah, jadwal/tautan PPDB, serta galeri aset yang telah disetujui. Data belum resmi bernilai null dan tampil “Menunggu konfirmasi/data”, bukan angka rekaan. Hanya isi `map_url` dan `admission_url` dengan HTTPS resmi yang telah diverifikasi. Galeri statis tidak diklaim berasal dari publikasi MySQL.

Sorotan otomatis punya tombol Jeda/Lanjutkan, berhenti saat diarahkan kursor, dan menjadi galeri yang dapat digulir manual saat fokus, JavaScript mati, atau perangkat meminta pengurangan animasi. Menu publik serta semua tautan/list/detail tetap bekerja tanpa JavaScript.

### Kontrak rute

| Metode | URL | Nama route | Hasil |
| --- | --- | --- | --- |
| GET | `/admin/login` | `admin.login` | `admin.login` |
| POST | `/admin/login` | `admin.login.store` | Autentikasi server; regenerasi sesi |
| POST | `/admin/logout` | `admin.logout` | Logout dan invalidasi sesi |
| GET | `/admin/publikasi` | `admin.publikasi.index` | `admin.publications.index` |
| GET | `/admin/publikasi/buat` | `admin.publikasi.create` | `admin.publications.form` tanpa `$item` |
| POST | `/admin/publikasi` | `admin.publikasi.store` | Simpan konten baru |
| GET | `/admin/publikasi/{id}/edit` | `admin.publikasi.edit` | `admin.publications.form` dengan `$item` |
| PATCH | `/admin/publikasi/{id}` | `admin.publikasi.update` | Simpan isian, pertahankan status/slug/waktu terbit |
| PATCH | `/admin/publikasi/{id}/terbitkan` | `admin.publikasi.publish` | Ubah draf menjadi terbit |
| PATCH | `/admin/publikasi/{id}/tarik` | `admin.publikasi.unpublish` | Kembali ke draf |
| GET | `/admin/publikasi/{id}/hapus` | `admin.publikasi.confirm-delete` | `admin.publications.delete`; tidak menghapus |
| DELETE | `/admin/publikasi/{id}` | `admin.publikasi.destroy` | Hapus setelah konfirmasi |

Rute GET konfirmasi hapus adalah tambahan pendukung untuk browser tanpa JavaScript. Tetap lindungi dengan `auth`, gunakan lookup ID dan 404 bila tidak ada. Dengan JavaScript, tautan yang sama membuka dialog; Batal/Escape tidak mengirim permintaan.

### Data untuk view

- **Daftar:** `$daftar` berupa `LengthAwarePaginator` hasil kueri MySQL, `$selectedType` (`''` atau jenis valid), `$selectedStatus` (`''`, `draft`, `published`), dan `$operator`.
- **Tambah:** `$selectedType` berisi jenis valid, default `announcement`, serta `$operator`. Tidak mengirim `$item`.
- **Edit/konfirmasi hapus:** `$item` berisi publikasi nyata dan `$operator`.
- **Properti publikasi:** `id`, `type`, `title`, `body`, `slug`, `status`, `published_at`, `updated_at`, `event_date`, `location`. Gunakan cast tanggal Laravel/Carbon. `published_at`, `event_date`, `location` boleh null sesuai PRD.
- Daftar memakai parameter GET `type`, `status`, dan `page`. Filter dan pagination harus terjadi di backend. Pertahankan query dengan `withQueryString()`; contoh `Publication::query()->...->paginate(15)->withQueryString()`.
- Yahya memiliki tampilan publik dan admin; Khaidir memastikan kueri dan hak akses server, termasuk HTTP 404 untuk URL draf. View admin tidak menentukan hak akses publik.

### Isian dan perilaku form

| Form/tindakan | Payload |
| --- | --- |
| Masuk | `email`, `password`, `_token` |
| Tambah | `type`, `title`, `body`, `status=draft` atau `published`, `_token` |
| Agenda | Tambahan `event_date` dan `location` |
| Edit | `type`, `title`, `body`, isian agenda jika sesuai, `_token`, `_method=PATCH`; tidak mengirim status/slug/waktu terbit |
| Terbit/tarik | `_token`, `_method=PATCH` ke route masing-masing |
| Hapus | `_token`, `_method=DELETE` |
| Keluar | `_token` |

Jenis pada layar edit tetap, mengikuti desain yang disepakati. Backend harus memastikan jenis tidak berubah melalui manipulasi request. `author_id`, slug, waktu terbit, dan status pada edit ditentukan server, bukan input tersembunyi.

Judul dan lokasi dibatasi 160 karakter di tampilan. Samakan validasi server: jenis/status di daftar yang diizinkan, judul/isi wajib, tanggal valid wajib untuk Agenda, lokasi opsional. Jika status pada create hilang, tolak dengan galat validasi; jangan menerbitkan secara implisit.

Saat galat, gunakan validation error bag Laravel dan `withInput()`/mekanisme validasi bawaan. **Jangan mem-flash kata sandi.** View memakai `old()` untuk isian nonrahasia, `@error` untuk pesan per bidang, serta escaping Blade `{{ }}` untuk konten.

Sesudah penyimpanan berhasil, redirect dengan `session('success')`. Saat operasi gagal, tampilkan `session('error')` atau error bag; jangan memberi pesan sukses sebelum transaksi selesai. Seluruh pesan buatan backend harus dalam Bahasa Indonesia. Tidak ada editor HTML kaya atau unggah foto pada tahap ini.

Status di form edit menggunakan permintaan terpisah. Jika isian berubah, JavaScript menahan terbit/tarik/hapus dan meminta pengguna menyimpan dahulu; tidak ada penyimpanan diam-diam. Tanpa JavaScript, petunjuk yang sama tetap tampil. Simpan perubahan tidak mengubah waktu terbit.

## Pengujian Yahya dan tim

Jalankan server di terminal pertama. Di terminal kedua, dari folder proyek:

```powershell
py -B portal\tests\admin_ui.py
py -B portal\tests\public_ui.py
```

Pengujian memakai Python Playwright dan Chrome yang sudah digunakan alat uji desain. Pada laptop baru yang belum memilikinya: pasang Python dan Chrome, lalu `py -m pip install playwright`.

Uji merender Blade di 1440, 1024, 390, dan 320 px: aset, overflow, menu, filter, pagination, form dan payload CSRF/method spoofing, old input, pesan validasi, status yang belum disimpan, Escape/Batal, fokus dialog, konfirmasi tanpa JavaScript, dan respons 501 yang jujur.

Uji publik mencakup seluruh halaman dan detail, urutan grid dua berita terbaru, pagination, data kosong/tunggal, foto Tentang sekolah, menu keyboard, pause/reduced-motion Sorotan, navigasi tanpa JavaScript, serta contoh draf/jenis salah/URL tidak ada yang memberi 404. Jalankan keduanya setelah perubahan komponen bersama.

**Setelah integrasi Khaidir:** ulangi target demo PRD pada aplikasi sebenarnya. Pastikan login salah ditolak server, tamu tidak bisa mengakses/mengubah konten, draf tersimpan di MySQL tetapi URL publik 404, terbit/edit langsung terlihat, tarik/hapus menyembunyikan isi, data tetap setelah restart, agenda tanpa tanggal ditolak, dan logout menutup akses. Uji pratinjau ini tidak membuktikan salah satu perilaku backend tersebut.
