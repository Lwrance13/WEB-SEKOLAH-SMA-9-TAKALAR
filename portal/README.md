# Frontend publik dan panel admin SMA Negeri 9 Takalar

**Penanggung jawab frontend: Muh Yahya.** Sesuai revisi pembagian tugas, Muh Arfan Maulana hanya merancang UI/UX panel admin dan guru, bukan halaman publik. Acuan fitur: [PRD](../PRD.md).

## Status dan batas pekerjaan

Sudah tersedia: Beranda, Profil, Kontak, Penerimaan Siswa Baru, daftar/detail Berita, Pengumuman dan Agenda, serta halaman 404. Beranda mempertahankan Sorotan vertikal, galeri kegiatan, grid dua berita terbaru, pengumuman, agenda, dan foto Tentang sekolah.

Panel admin mencakup login split, menu HP, daftar konten, filter jenis/status, pagination, form tambah/edit, pesan validasi/sukses/gagal, tombol terbit/tarik, konfirmasi hapus, dan form logout. Aset sekolah, font, dan ikon tersedia lokal tanpa CDN atau build npm.

Pada lebar PC (>900 px), banner memakai foto sekolah penuh dengan teks di tengah; Tentang sekolah berada tepat setelah kotak akses cepat. Pada layar <=900 px, posisi Tentang sekolah tetap setelah Pengumuman/Agenda dan banner tetap memakai desain sebelumnya. Partial Tentang sekolah dipakai di dua posisi dengan hanya satu terlihat/dapat difokuskan sesuai media query, termasuk tanpa JavaScript.

Visi dan delapan misi pada Profil ditranskripsi dari foto papan sekolah yang diberikan tim (`WhatsApp Image 2026-11-28 at 02.41.56.jpeg`), disimpan pada `site.vision` (teks) dan `site.missions` (daftar teks). Informasi lain yang belum diterima tetap menunggu konfirmasi.

MVP publikasi ada di `backend/khaidir` (`6710c90`, [PR #1](https://github.com/Lwrance13/WEB-SEKOLAH-SMA-9-TAKALAR/pull/1)). Perluasan di `backend/khaidir-guru` menambahkan login `/guru/login`, jadwal, absensi, koreksi, rekap dan ekspor privat. Lihat [setup akun dan penugasan guru](../docs/backend-khaidir/setup-guru.md) dan [hasil uji serta batas PDF/notifikasi](../docs/backend-khaidir/serah-terima-guru.md). **Pengiriman ke wali tidak aktif.** Pratinjau Yahya tetap terpisah dan menggunakan fixture baca-saja.

- **Arfan (UI/UX admin/guru saja):** rancang dan tinjau login, navigasi, publikasi admin, jadwal, kelas/siswa, absensi/koreksi, rekap, dan pratinjau notifikasi guru pada HP/laptop sesuai frontend yang ada. Tidak mendesain publik atau membuat backend. Langkah dan checklist ada di panduan tim halaman 4, 9–10.
- **Yahya (seluruh frontend):** miliki view publik/admin/guru, layout/component, aset `public/site`, `public/admin`, `public/guru`, serta uji antarmuka.
- **Khaidir (backend/database):** integrasikan Blade ke aplikasi Laravel, lengkapi kontrak di bawah, autentikasi, CSRF, validasi, dan MySQL.
- **Syahlan (deployment):** pasang aplikasi lengkap setelah integrasi; jangan menerbitkan server atau fixture pratinjau. Uji coba sekolah di InfinityFree mengikuti [panduan deploy](../docs/deploy-syahlan/infinityfree.md).

## Menyiapkan backend dari clone bersih (Windows/Laragon)

### 1. Ambil versi yang berisi aplikasi Laravel

Untuk MVP gunakan `backend/khaidir` pada revisi yang diajukan di PR #1. Untuk absensi gunakan `backend/khaidir-guru`, bukan commit MVP. Cocokkan SHA dengan versi yang sedang diuji; jangan menyalin `.env` atau `vendor` dari laptop lain.

Setelah `backend/khaidir` tersedia di origin, buka PowerShell di folder induk yang kosong:

```powershell
git clone --branch backend/khaidir https://github.com/Lwrance13/WEB-SEKOLAH-SMA-9-TAKALAR.git portal-tim
```

Lanjutkan hanya jika clone berhasil. Jika tim membagikan SHA pada branch lain, clone branch yang memuat SHA tersebut ke `portal-tim`, lalu di dalam clone jalankan `git switch --detach SHA_BACKEND` (ganti `SHA_BACKEND` dengan SHA dari tim). Dari **akar clone**, cocokkan `git rev-parse HEAD` dengan revisi serah terima dan periksa isi commit, bukan hanya nama branch:

```powershell
git rev-parse HEAD
foreach ($p in 'artisan','bootstrap/app.php','routes/web.php','app/Console/Commands/CreateOperator.php','composer.lock','.env.example','.env.testing.example','phpunit.xml','tests/TestCase.php') {
	git cat-file -e "HEAD:portal/$p"
	if ($LASTEXITCODE -ne 0) { throw "Commit ini tidak memuat portal/$p. Minta revisi backend." }
}
Set-Location portal
```

### 2. Periksa PHP dan pasang dependensi dari lockfile

Gunakan PowerShell dengan PATH Laragon (misalnya buka Terminal Laragon, lalu ketik `powershell`). Siapkan PHP CLI sesuai `composer.json` (`^8.2`; PHP 8.3 cocok dengan lockfile ini), Composer 2, dan MySQL lokal (misalnya MySQL 8.4 di Laragon). Mulai layanan **MySQL**; Apache tidak diperlukan untuk `artisan serve`.

```powershell
where.exe php
php -v
php --ini
php -m
composer --version
composer check-platform-reqs --lock
```

Cocokkan PHP pada keluaran Composer dengan PHP CLI Laragon. Pastikan `pdo_mysql` aktif; periksa juga `mbstring`, `openssl`, `fileinfo`, `dom`, `xml` dan `xmlwriter` untuk Laravel/PHPUnit. Jika pemeriksaan gagal, aktifkan ekstensi yang dilaporkan pada `php.ini` CLI yang ditunjukkan `php --ini`, lalu ulangi. Dari `portal/`, jalankan `composer install` **termasuk dependensi dev**, lalu `composer check-platform-reqs`. Jangan memperbarui lockfile atau melewati pemeriksaan platform. PHP harus bisa menulis ke `storage/` dan `bootstrap/cache/`.

### 3. Pisahkan database pengembangan dan tes

Untuk pemasangan baru, buka pengelola MySQL Laragon sebagai administrator **lokal**. Buat dua skema **kosong** (`utf8mb4`) dan dua akun TCP lokal dengan sandi berbeda. Jika nama sudah dipakai, berhenti dan cek pemilik serta isinya; jangan mengosongkan skema atau mengubah hak akun lama.

| Tujuan | Skema | Akun MySQL di `127.0.0.1` | Berkas lokal |
| --- | --- | --- | --- |
| Pengembangan dan login operator | `sman9takalar_dev` | `sman9_dev` | `.env` |
| Migration dan PHPUnit untuk tes | `sman9takalar_test` | `sman9_test` | `.env.testing` |

Beri tiap akun hak **hanya pada skema di barisnya**: `SELECT`, `INSERT`, `UPDATE`, `DELETE` untuk data; `CREATE`, `ALTER`, `INDEX`, `REFERENCES` untuk migration, indeks dan foreign key. Jangan beri hak global, `DROP`, `GRANT OPTION`, atau akses ke skema pasangannya. Saat mengatur izin tingkat skema, pastikan `_` pada nama skema diperlakukan sebagai karakter literal, bukan pola. Jangan gunakan akun admin MySQL sebagai akun aplikasi.

Sebelum migration, masuk lewat klien MySQL sebagai **masing-masing akun** pada `127.0.0.1:3306`. Pilih skemanya, lalu periksa `SELECT DATABASE(), CURRENT_USER();`, `SHOW TABLES;` (kosong pada setup baru) dan `SHOW GRANTS;`. Memilih skema pasangan harus ditolak. Jika tidak, perbaiki isolasi sebelum melanjutkan.

### 4. Isi konfigurasi lokal dan buat kunci sekali

Dari `portal/`, salin template **hanya bila berkas tujuan belum ada**:

```powershell
if (-not (Test-Path -LiteralPath '.env')) { Copy-Item -LiteralPath '.env.example' -Destination '.env' }
if (-not (Test-Path -LiteralPath '.env.testing')) { Copy-Item -LiteralPath '.env.testing.example' -Destination '.env.testing' }
```

Isi `DB_PASSWORD` langsung di masing-masing berkas privat sesuai akun pada tabel. Pertahankan `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, dan `SITE_DEMO=false`. Di dev gunakan `APP_ENV=local`, sesi/cache `file`; di tes gunakan `APP_ENV=testing`, sesi/cache `array`. Antrean keduanya `sync`. Jangan salin `.env` dev ke `.env.testing` atau bagikan kunci dan sandi.

Pastikan terminal tidak menimpa konfigurasi berkas melalui `APP_ENV`, `APP_KEY`, `DB_URL`, `DB_*` atau variabel cache/koneksi lain. Gunakan clone lokal tanpa cache konfigurasi. Jika ada cache lama, jalankan `php artisan config:clear` pada clone lokal sebelum meneruskan. **Hanya jika berkas baru dibuat dan baris `APP_KEY=` masih kosong**, jalankan `php artisan key:generate` untuk `.env`, atau `php artisan key:generate --env=testing` untuk `.env.testing`. Lakukan pemeriksaan ini terpisah untuk tiap berkas; jangan buat ulang kunci yang sudah ada.

### 5. Migrasikan dev dan buat operator pertama

1. Pastikan `.env` menunjuk ke `sman9takalar_dev` sebagai `sman9_dev`. Jalankan `php artisan migrate`, lalu `php artisan migrate:status`. Untuk MVP, `create_users_table` dan `create_publications_table` harus `Ran`. Untuk branch guru, pastikan juga `create_attendance_tables` sudah `Ran`. Tidak perlu seeder untuk memulai.
2. Jalankan **`php artisan operator:create`** di terminal interaktif. Isi email dan nama operator. Ketik sandi **langsung di prompt tersembunyi** dan ulangi; minimal 12 karakter, maksimal 72 byte. Jangan taruh sandi operator di argumen, `.env`, Git, tangkapan layar, atau chat. Perintah tidak mengubah nama/sandi operator yang sudah ada dan tidak menaikkan hak pengguna nonoperator.

### 6. Jalankan tes backend pada skema tes saja

Periksa lagi pasangan `sman9takalar_test` / `sman9_test` di `.env.testing`. **Migration Artisan tidak dilindungi guard PHPUnit**: jangan lanjut jika ada override, `DB_URL`, socket, atau koneksi baca/tulis alternatif. Dari `portal/`, jalankan berurutan dan berhenti jika satu langkah gagal:

```powershell
php artisan migrate --env=testing
php artisan migrate:status --env=testing
php vendor/bin/phpunit
```

Pastikan semua migration pada branch yang diuji berstatus `Ran` di skema **tes**. Suite memakai `phpunit.xml` dan `Tests\TestCase` untuk menolak konfigurasi yang salah. Tes konkurensi memakai koneksi terpisah dan membersihkan fixture miliknya. Tidak perlu server web, operator nyata, atau data demo. Jika guard menolak, periksa konfigurasi tes, bukan menonaktifkan guard. Lihat [petunjuk tes backend](tests/README.md).

## Mencoba alur operator di aplikasi nyata

1. Untuk mencoba login sungguhan, jalankan `php artisan serve`, lalu buka `/admin/login` pada alamat yang dicetak Artisan (bukan server pratinjau). Operator mendapat sesi baru dan diarahkan ke `/admin/publikasi`. Daftar menampilkan 15 konten per halaman, dari yang terakhir diperbarui; filter jenis dan status tetap aktif ketika pindah halaman. **Tambah konten** tanpa pilihan jenis membuka form Pengumuman. **Ubah** dan **konfirmasi hapus** membaca ID dari MySQL; ID yang tidak ada memberi 404. Membuka form tidak mengubah data. Tamu diarahkan ke login (JSON: 401); akun tanpa izin mendapat 403. Akun nonoperator, email tak dikenal dan sandi salah mendapat pesan yang sama pada form login. Setelah enam kiriman form dari satu IP dalam satu menit, percobaan berikutnya mendapat 429 hingga batas waktu berakhir.
2. Untuk membuat konten, isi **Jenis**, **Judul**, dan **Isi**. Khusus Agenda, isi **Tanggal kegiatan**; lokasi opsional. Klik **Simpan draf** atau **Terbitkan**. Setelah berhasil, daftar menampilkan judul dan status baru. Draf belum punya waktu terbit; untuk konten langsung terbit, server mengisi waktu saat penyimpanan. Judul sama pada jenis yang sama tidak menimpa konten lama. Jika form ditolak, periksa pesan di form lalu kirim kembali; tidak ada publikasi baru.
3. Pilih **Ubah**, lalu **Simpan perubahan** untuk menyimpan judul, isi, atau detail Agenda. ID, tautan, penulis, status, dan waktu terbit tetap. **Terbitkan** mengisi waktu terbit saat draf berubah menjadi terbit. **Tarik ke draf** mengosongkannya. Kedua tombol itu tidak menyimpan isian edit dan mengulangi tindakan yang sama tidak mengganti waktu terbit. Jika draf yang sudah ditarik diterbitkan lagi, server mencatat waktu terbit baru pada ID dan tautan yang sama.
4. Pilih **Hapus** dan periksa judul pada konfirmasi. Dengan JavaScript, konfirmasi muncul sebagai dialog; tanpa JavaScript, terbuka halaman konfirmasi. **Batal** tidak mengubah apa pun. Menekan **Hapus** pada konfirmasi menghapus permanen publikasi dengan ID tersebut dan mengembalikan operator ke daftar. Jika operator lain sudah menghapusnya, permintaan berikutnya mendapat 404; tidak ada konten lain yang ikut terhapus.
5. Pilih **Keluar** di menu panel. Aplikasi mengakhiri sesi dan mengarahkan kembali ke form login. Buka kembali `/admin/publikasi` dari browser yang sama: operator harus masuk lagi. Membuka `/admin/logout` lewat bilah alamat tidak mengeluarkan pengguna karena logout hanya menerima POST dengan token CSRF yang valid.

**Opsional: data latihan.** Hanya pada database khusus latihan di lingkungan `APP_ENV=local` atau `demo`, aktifkan `SITE_DEMO=true` dan pastikan konfigurasi aktif sudah memuat nilai tersebut. Setelah operator tersedia, jalankan `php artisan db:seed --class=DemoSeeder`. Seeder memakai operator dengan ID terkecil sebagai penulis satu draf `[DEMO]`, tidak membuat akun, dan tidak menimpa isi jika dijalankan kembali. `php artisan db:seed` tanpa nama kelas tidak mengisi data apa pun. Di staging atau produksi, `DemoSeeder` ditolak, termasuk dengan `--force`. Mengembalikan `SITE_DEMO=false` **tidak menghapus** data yang sudah tersimpan.

## Menjalankan pratinjau di laptop Yahya

Prasyarat: PHP 8.2 atau versi yang didukung lockfile, Composer, dan ekstensi yang diminta Composer. MySQL tidak perlu berjalan untuk pratinjau ini.

Di terminal PowerShell, dari folder `portal`:

```powershell
composer install
php -S 127.0.0.1:8793 -t public tools\preview.php
```

Buka **http://127.0.0.1:8793/** untuk situs publik atau **http://127.0.0.1:8793/admin/login** untuk panel. Biarkan terminal terbuka; tekan `Ctrl+C` untuk berhenti. Tidak ada akun login pratinjau. Gunakan tautan **Daftar konten** di bilah kuning untuk membuka layar operator. Perintah lama dengan `tools\preview-admin.php` tetap bekerja.

Bilah kuning menyediakan contoh login salah, validasi agenda, daftar kosong, pesan sukses, dan pesan gagal. **Semua POST/PUT/PATCH/DELETE menjawab HTTP 501 “Backend belum tersambung”**, bukan sukses. Pesan sukses hanya contoh yang diberi label, bukan bukti data tersimpan. Semua GET admin/guru sengaja terbuka untuk tinjauan lokal.

Portal guru: **http://127.0.0.1:8793/guru/login** atau tautan **Masuk guru** di footer publik. Pilih **Buka demo guru** tanpa akun. Coba tanggal kemarin pada Jadwal untuk melihat dua pertemuan kelas X-1 yang sudah dicatat. Form baru: `/guru/pertemuan/1/absensi`; koreksi: `/guru/pertemuan/2/absensi`. `?scenario=validation` pada form menunjukkan contoh galat/old input; `?scenario=login-error` pada login dan `?scenario=empty` pada daftar/rekap/notifikasi menampilkan keadaan terkait. Fixture selalu fiktif dan direset setiap permintaan.

Renderer hanya melayani loopback, tidak membaca `.env` proyek, dan menyimpan cache Blade di direktori sementara sistem `sman9-admin-preview-*`. Jangan menyalin `tools/preview.php`, `tools/preview-admin.php`, `tools/public-routes.php`, fixture, atau view `preview-*` sebagai implementasi backend. Tambahkan `?scenario=empty` atau `?scenario=one` pada Beranda/daftar publik untuk menguji data kosong atau tunggal.

## Serah terima ke Khaidir

### Berkas yang diintegrasikan

1. Pertahankan `config/admin.php`, `config/site.php`, `config/attendance.php`, seluruh `resources/views`, `public/admin`, `public/site`, dan `public/guru` ketika melengkapi kerangka Laravel di folder ini. Jangan menimpa file anggota lain tanpa menyamakan perubahan.
2. `config/admin.php` menyimpan label jenis, ikon, dan jalur publik. Navbar publik mengarah ke `/`; detail memakai `/pengumuman/{slug}`, `/berita/{slug}`, atau `/agenda/{slug}`.
3. Middleware `web` harus aktif: sesi, CSRF, old input, dan validation error bag. Semua rute pengelolaan dan logout memakai `auth`; pengelolaan publikasi juga wajib izin operator, bukan sekadar login (akun guru tidak boleh masuk admin). Login memakai `guest` serta pembatasan percobaan masuk. Arahkan tamu panel publikasi ke route `admin.login`.
4. Controller harus mengirim `$operator = $request->user()` pada seluruh halaman selain login. Jangan mengirim akun contoh dari fixture.
5. Jangan mengaktifkan `$adminPreview`, `$teacherPreview` atau `$frontendPreview` di aplikasi utama. Controller nyata tidak mengambil data dari `tools/fixtures` atau route dalam `tools`. `SITE_DEMO=true` hanya untuk lingkungan lokal/demo; di produksi gunakan data terkonfirmasi dan `SITE_DEMO=false`.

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

**Uji Beranda di aplikasi nyata (T022):** buka `/` dan `/pengumuman` tanpa login. Terbitkan satu Pengumuman baru di panel operator lalu muat ulang kedua halaman: judul dan tautannya muncul di keduanya. Setelah **Tarik ke draf**, muat ulang lagi: keduanya tidak lagi menampilkannya. Agenda hari ini tetap masuk ringkasan sampai tanggal berganti di Makassar; bila tidak ada konten yang memenuhi syarat, bagian terkait menampilkan pesan kosong.

**Uji Pengumuman di aplikasi nyata (T021):** buka `/pengumuman` di jendela privat tanpa login. Daftar memuat 10 pengumuman terbit per halaman, yang terbaru lebih dahulu. Buka salah satu judul untuk membaca isi dan paling banyak tiga pengumuman lain. Setelah operator menarik konten ke draf, muat ulang: judul hilang dari daftar dan rekomendasi, serta URL detail yang sama menjawab 404. Berita dan Agenda dengan slug yang sama bukan pengganti Pengumuman tersebut.

**Uji Berita (T025):** buat satu Pengumuman dan satu Berita dengan judul sama tetapi isi berbeda. Setelah keduanya terbit, buka `/pengumuman/{slug}` dan `/berita/{slug}` tanpa login: masing-masing harus menampilkan isi sesuai jenis. `/berita` menampilkan 10 berita terbit per halaman; bagian **Berita lainnya** hanya memuat berita terbit selain berita yang sedang dibaca. Tarik Berita ke draf atau hapus: URL Berita menjadi 404, sedangkan URL Pengumuman tetap bisa dibaca.

**Agenda (T026):** `/agenda` menampilkan 10 kegiatan terbit per halaman, mulai hari ini menurut WITA dan diurutkan dari tanggal kegiatan terdekat. Saat tanggal berganti, kegiatan kemarin hilang dari daftar, Beranda, dan **Agenda lainnya**. Tautan `/agenda/{slug}` tetap dapat dibuka selama kegiatan itu masih terbit. Agenda draf, terhapus, atau slug yang hanya dimiliki jenis lain memberi 404.

**Kueri Khaidir:** filter `status=published` pada semua sumber publik termasuk detail dan artikel terkait. Berita/Pengumuman urut `published_at DESC, id DESC`. Agenda mendatang mulai hari ini di `Asia/Makassar`, urut `event_date ASC, id ASC`. Detail agenda lama yang masih terbit boleh dibuka; jangan munculkan dalam daftar agenda mendatang. Lookup detail memakai jenis + slug; gunakan `firstOrFail()` agar draf, jenis yang salah, dan konten terhapus mengembalikan HTTP 404 dengan view `errors/404.blade.php`. View menerima data yang sudah aman ditampilkan; jangan mengandalkan penyembunyian CSS atau JavaScript.

Properti publikasi sama dengan kontrak admin. `body` berupa teks biasa yang di-escape Blade, bukan HTML mentah. `photo` dan `alt` opsional untuk presentasi: `photo` berupa nama file lokal di `public/site/images`, bukan URL bebas. Tanpa foto, kartu menampilkan placeholder yang jelas. Kolom foto dan unggah media tidak diwajibkan skema MVP; Khaidir dapat memberi atribut presentasi tanpa mengubah skema.

`config/site.php` menampung informasi statis sekolah, angka data sekolah, jadwal/tautan PPDB, serta galeri aset yang telah disetujui. Data belum resmi bernilai null dan tampil “Menunggu konfirmasi/data”, bukan angka rekaan. Hanya isi `map_url` dan `admission_url` dengan HTTPS resmi yang telah diverifikasi. Galeri statis tidak diklaim berasal dari publikasi MySQL.

Sorotan otomatis punya tombol Jeda/Lanjutkan, berhenti saat diarahkan kursor, dan menjadi galeri yang dapat digulir manual saat fokus, JavaScript mati, atau perangkat meminta pengurangan animasi. Menu publik serta semua tautan/list/detail tetap bekerja tanpa JavaScript.

Parallax bersama di `public/site/parallax.css` dan `parallax.js` dimuat oleh layout publik, admin, dan guru (termasuk login). Foto banner/login bergerak saat halaman digulir; halaman lain memakai lapisan latar dekoratif pada judul/footer/sidebar/area panel. Teks, form, tombol dan tabel tidak ditransformasi. Gerak dibatasi 24 px pada laptop dan 10 px pada layar <=900 px, dengan foto diperbesar secukupnya agar tepi kosong tidak muncul. Efek tidak berjalan terus-menerus: pembaruan lewat `requestAnimationFrame` hanya saat scroll/resize/perubahan ukuran; nonaktif ketika tab tersembunyi, cetak, atau `prefers-reduced-motion: reduce`. Tanpa JavaScript, desain statis tetap utuh. Jangan menghapus aset bersama ini ketika hanya mengintegrasikan portal admin/guru.

Judul dan label sambutan mendapat masking teks satu kali ketika masuk viewport (1.200 ms, easing lembut di awal/akhir), tanpa memecah teks menjadi huruf atau mengubah struktur pembaca layar. Judul yang berisi tautan, pesan galat, dan dialog tidak dimasking. Teks tidak disembunyikan sambil menunggu JavaScript/observer. Transisi antarhalaman memakai cross-document View Transitions bawaan browser untuk navigasi satu origin (fade keluar 600 ms, masuk 700 ms secara bersamaan), bukan router atau penundaan klik. Browser tanpa dukungan memakai navigasi biasa; browser tanpa `view-transition-name` mendapat fade masuk ringan 700 ms. Form, download, tab baru, anchor, Back/Forward, dan peringatan isian belum disimpan tetap mengikuti browser. Masking/transisi nonaktif pada reduced-motion dan cetak; pemulihan dari back-forward cache membersihkan sisa animasi.

Opt-in View Transitions diletakkan di awal `<head>` ketiga layout agar tersedia sebelum browser menampilkan dokumen tujuan. Jangan memindahkannya ke media query atau hanya ke stylesheet eksternal: pada Chrome yang diuji, itu dapat membatalkan transisi saat navigasi. `<noscript>` mematikan opt-in untuk menjaga navigasi tanpa JavaScript; pada reduced-motion animasi snapshot dimatikan lewat CSS. Efek ini tidak memanggil `preventDefault()` atau menunda submit/link.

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

## Kontrak portal guru dan absensi

**Lingkup:** frontend absensi manual siswa per pertemuan mata pelajaran. Bukan sistem presensi guru/GPS/QR. Pembuatan akun, master siswa/kelas/mapel dan penugasan dikerjakan Khaidir/operator; halaman Kelas & siswa saat ini hanya membaca daftar. Guru dapat menambah jadwal untuk kelas yang ditugaskan dengan memilih mapel dari daftar operator. Hak operator untuk mengisi absensi menggunakan layar yang sama dengan otorisasi server, bukan akun guru bersama.

### Route bernama

| Metode | URL | Nama route | View/tindakan |
| --- | --- | --- | --- |
| GET / POST | `/guru/login` | `teacher.login` / `teacher.login.store` | `teacher.login` / autentikasi akun masing-masing |
| POST | `/guru/logout` | `teacher.logout` | Invalidasi sesi |
| GET | `/guru` | `teacher.dashboard` | `teacher.dashboard`, filter `date`, `class_id` |
| GET | `/guru/jadwal/tambah` | `teacher.schedule.create` | `teacher.schedule`, form jadwal sekali/mingguan |
| POST | `/guru/jadwal` | `teacher.schedule.store` | Simpan jadwal langsung aktif setelah lolos validasi; demo 501 |
| GET | `/guru/kelas` | `teacher.classes` | `teacher.classes`, kelas dan siswa dalam penugasan |
| GET | `/guru/pertemuan/{id}/absensi` | `teacher.attendance` | `teacher.attendance`, pertemuan baru atau koreksi |
| PUT | `/guru/pertemuan/{id}/absensi` | `teacher.attendance.save` | Simpan atomik seluruh siswa per pertemuan |
| GET | `/guru/rekap` | `teacher.report` | `teacher.report`, filter `period=day/month`, `date=Y-m-d`, `month=Y-m`, `class_id` |
| GET | `/guru/rekap/ekspor/{format}` | `teacher.export` | `xlsx`/`pdf`, filter sama dengan rekap; demo memberi 501 |
| GET / POST | `/guru/notifikasi` | `teacher.notifications` / `teacher.notifications.send` | Daftar tinjauan / kirim setelah konfirmasi; demo memberi 501 |

Semua route kecuali login wajib sesi dan policy absensi. Arahkan tamu ke `teacher.login`. Jangan mengizinkan query `class_id`/ID pertemuan memperluas hak guru. Filter tanggal valid dengan format tepat; kelas tidak tersedia ditolak. Layout membutuhkan `$guru` (`name`, `email`) dan error bag standar; `$teacherPreview` hanya pada alat lokal.

### Data view

- **Tambah jadwal:** `$classes` koleksi kelas berizin (`id`, `name`) dan `$subjects` daftar mapel aktif dari operator (`id`, `name`). Jangan membatasi pilihan mapel pada teks `class.subject` dari fixture; jadwal baru memakai `subject_id`. Jika salah satu daftar kosong, form tidak tersedia. Coba `/guru/jadwal/tambah?scenario=schedule-error` untuk contoh old input/galat jam; `?scenario=empty` untuk daftar belum tersedia.

- **Kelas:** koleksi `$classes`, item `id`, `name`, `subject`; `$students`: `id`, `name`, `class_id`. Gunakan ID internal, tidak perlu menampilkan NISN/NIK atau kontak wali.
- **Jadwal:** `$classes`, `$meetings`, `$date` (Y-m-d), `$classId` (string atau kosong). Pertemuan berisi `id`, `class_id`, `class_name`, `subject`, `date` (Carbon), `start`/`end` (H:i WITA), `period` (label jam), `recorded` (bool), `version` (integer).
- **Isian:** `$meeting`, `$students` roster pertemuan, `$records` koleksi di-key oleh `student_id` dengan `status` dan `note`, `$history` koleksi `at` (Carbon), `actor`, `description` berupa audit nyata. Halaman tanpa siswa tidak menyediakan tombol simpan.
- **Rekap:** `$classes`, `$filters` (`period`, `date`, `month`, `class_id`), `$meetings`, `$rows`. Baris berisi `student`, `class_name`, `counts` dengan key berurutan `present`, `excused`, `sick`, `absent`; `unrecorded`, `total`. `sum(counts) + unrecorded = total`. Hitung siswa-pertemuan, bukan hari; dua jadwal pada tanggal sama tetap dua. Gunakan roster historis agar siswa pindah kelas tidak mengubah rekap lama. Pertemuan mendatang/berisi kosong tidak pernah dihitung alpa.
- **Notifikasi:** `$notifications`, tiap item `student`, `meeting` dari catatan ketidakhadiran yang sudah tersimpan dan layak ditinjau. Kirim koleksi kosong bila tidak ada kandidat; jangan memakai fixture sebagai fallback. Pesan umum tidak menyertakan alasan medis/catatan. Status pengiriman nyata dan riwayat provider perlu disambungkan saat backend tersedia; UI demo tidak mengklaim pesan terkirim.

### Payload dan aturan server

**Tambah jadwal:** `_token`, `class_id`, `subject_id`, `kind=once|weekly`, `start_time`/`end_time` (H:i WITA), `period` (label jam, wajib, maksimal 30 karakter). Jenis `once` mewajibkan `date` (Y-m-d); jenis `weekly` mewajibkan `weekday` (ISO 1=Senin sampai 7=Minggu), `start_date` dan `end_date` (inklusif). Rentang mingguan harus memuat setidaknya satu hari yang dipilih. Jam selesai harus lebih besar dari jam mulai pada hari yang sama; tidak ada sesi lintas tengah malam. Akhir rentang boleh sama dengan awal jika cocok dengan hari pilihan.

Form JavaScript menyembunyikan/menonaktifkan bidang jenis lain, mengecek urutan jam/tanggal dan keberadaan hari dalam rentang. Tanpa JavaScript kedua bagian tanggal tetap terlihat dan tidak `required` secara HTML supaya perpindahan jenis tidak terhalang bidang yang tidak dipakai; backend wajib `required_if`, validasi tanggal kalender, dan mengabaikan bidang jenis lain (termasuk nilai kosong yang ikut terkirim). Validasi frontend bukan pemeriksaan bentrok jadwal.

Khaidir memverifikasi kelas dalam penugasan, mapel aktif yang boleh dipilih, serta guru dari sesi. Jangan menerima `teacher_id`/status aktif dari browser. Sekali lolos pemeriksaan, jadwal langsung aktif tanpa approval operator. Untuk mingguan, buat pertemuan sesuai rentang/hari secara atomik dan idempoten; periksa konflik seluruh kemunculan terhadap guru maupun kelas, termasuk request bersamaan. Interval berurutan yang tepat bersambung tidak bentrok (`mulaiA < selesaiB && selesaiA > mulaiB`). Jangan membuat sebagian rangkaian atau menimpa absensi yang sudah ada. Tolak konflik dengan error bag dan pertahankan input; hanya beri pesan sukses setelah commit transaksi. Jika kebijakan kalender/libur atau batas rentang semester dibutuhkan, sepakati dengan sekolah dan tampilkan secara eksplisit, jangan diam-diam melewati tanggal. Demo tidak menyimpan jadwal atau membuat pertemuan; POST tetap 501.

Form kehadiran mengirim `_token`, `_method=PUT`, `version`, `attendance[student_id][status]`, `attendance[student_id][note]`, serta `reason` wajib untuk koreksi. `status` hanya `present/excused/sick/absent`; kosong ditolak pada penyimpanan lengkap. Catatan maksimal 250 karakter; alasan koreksi maksimal 500. Tidak ada status Hadir otomatis ketika halaman dibuka. Tombol **Isi yang kosong: Hadir** adalah tindakan eksplisit dan tidak mengganti pilihan lain. JavaScript memperingatkan ketika meninggalkan form yang berubah; tanpa JavaScript, form dan validasi HTML tetap tersedia tetapi konfirmasi meninggalkan halaman tidak aktif.

Khaidir memvalidasi roster tepat (tidak kurang, duplikat, atau siswa kelas lain), izin penugasan, tanggal/jam sesuai kebijakan sekolah, versi terbaru, dan semua status di server. Transaksi menyimpan seluruh roster atau tidak sama sekali. Unique key `(meeting_id, student_id)` mencegah duplikasi. Konflik versi harus memberi galat, bukan menimpa; identitas pengisi berasal dari sesi, tidak dari form. Catat perubahan lama/baru, waktu, pengubah, dan alasan secara atomik. Jangan hapus audit ketika absensi dikoreksi. Gunakan old input dan error key `attendance.1.status`/`reason`; jangan mem-flash kata sandi.

Migration `2026_12_02_000003_create_attendance_tables` menambah izin, kelas, siswa, keanggotaan historis, mapel, penugasan guru, jadwal, pertemuan, roster, absensi dan audit koreksi. `publications` tidak menampung absensi. Relasi wali, persetujuan kanal, dan riwayat pengiriman belum dibuat; pada aplikasi nyata POST notifikasi yang valid tetap ditolak, bukan dikirim atau diantrekan.

Ekspor memakai kueri/policy yang sama dengan rekap dan seluruh filter yang tampil. Simpan file sementara privat, jangan di `public`; terapkan mitigasi formula injection untuk sel Excel. Tombol Cetak pratinjau hanya memanggil dialog cetak browser dengan watermark demo, bukan menghasilkan laporan resmi.

POST notifikasi mengirim `_token`, `meeting_id`, `student_id`, `version`, `confirmed=1`. Backend memeriksa ulang kehadiran, versi dan izin; nomor/alamat wali serta isi pesan ditentukan server, bukan browser. Verifikasi persetujuan/penerima, gunakan antrean dan kunci idempotensi agar retry tidak menggandakan pesan. Bedakan menunggu/gagal/terkirim berdasarkan hasil provider; jangan melaporkan sukses sebelum ada bukti. Koreksi yang mengubah status harus membatalkan kandidat lama dan mengikuti kebijakan pemberitahuan koreksi sekolah. Kanal (WhatsApp/SMS/email), biaya, jadwal pengiriman, retensi, dan pengelola kontak wajib dikonfirmasi sebelum diaktifkan. Tidak ada panggilan provider dalam demo ini.

### Uji penerimaan setelah integrasi

1. Guru A tidak dapat melihat roster, rekap, ekspor, atau mengirim pesan dari kelas Guru B dengan mengganti URL/payload. Tamu tidak mendapat data siswa. Akun guru tidak mendapat hak admin publikasi.
2. Satu siswa di dua pertemuan sehari menghasilkan dua catatan; siswa tanpa catatan tetap belum dicatat, bukan alpa. Rekap cocok dengan periode WITA dan roster historis.
3. Simpan dan koreksi persisten setelah restart; alasan/audit ada; submit ganda dan konflik penyunting tidak menimpa diam-diam.
4. Ekspor sama dengan filter dan isi database; kegagalan ekspor/antrean jelas, tidak menghasilkan file/pesan sukses palsu.
5. Pengiriman ditolak bila penerima belum terverifikasi, persetujuan tidak ada, versi usang, atau pengirim tidak berizin. Retry tidak menggandakan pesan.

## Pengujian Yahya dan tim

Jalankan server di terminal pertama. Di terminal kedua, dari folder proyek:

```powershell
py -B portal\tests\admin_ui.py
py -B portal\tests\public_ui.py
py -B portal\tests\teacher_ui.py
py -B portal\tests\parallax_ui.py
```

Pengujian memakai Python Playwright dan Chrome yang sudah digunakan alat uji desain. Pada laptop baru yang belum memilikinya: pasang Python dan Chrome, lalu `py -m pip install playwright`.

Uji merender Blade di 1440, 1024, 390, dan 320 px: aset, overflow, menu, filter, pagination, form dan payload CSRF/method spoofing, old input, pesan validasi, status yang belum disimpan, Escape/Batal, fokus dialog, konfirmasi tanpa JavaScript, dan respons 501 yang jujur.

Uji publik mencakup seluruh halaman dan detail, urutan grid dua berita terbaru, pagination, data kosong/tunggal, foto Tentang sekolah, menu keyboard, pause/reduced-motion Sorotan, navigasi tanpa JavaScript, serta contoh draf/jenis salah/URL tidak ada yang memberi 404. Jalankan keduanya setelah perubahan komponen bersama.

Uji guru mencakup halaman responsif, absensi kosong (bukan otomatis hadir), isi massal tanpa menimpa status, payload PUT/CSRF, alasan koreksi wajib, old input/error, peringatan perubahan belum disimpan, hitungan rekap lintas pertemuan, filter tanggal/kelas, ekspor 501, konfirmasi notifikasi 501, cetak berlabel demo, data kosong dan form tanpa JavaScript. Uji ini tidak membuktikan otorisasi/persistensi/backend.

**Setelah integrasi Khaidir:** ulangi target demo PRD pada aplikasi sebenarnya. Pastikan login salah ditolak server, tamu tidak bisa mengakses/mengubah konten, draf tersimpan di MySQL tetapi URL publik 404, terbit/edit langsung terlihat, tarik/hapus menyembunyikan isi, data tetap setelah restart, agenda tanpa tanggal ditolak, dan logout menutup akses. Uji pratinjau ini tidak membuktikan salah satu perilaku backend tersebut.
