# Deploy uji coba ke InfinityFree

**Penanggung jawab:** Nur Syahlan Ruslan (deploy, backup, update) · **Pendamping:** Muh Yahya (paket dan tampilan), Khaidir (database dan akun)
**Tujuan:** uji coba di sekolah selama sekitar 1 bulan, tanpa biaya. Ini bukan hosting permanen.

InfinityFree mendukung PHP dan MySQL, tetapi **tidak menyediakan SSH, Composer, atau cron**. Karena itu semua yang biasanya dijalankan di server (`composer install`, `php artisan migrate`, `operator:create`) dikerjakan di laptop. Ke server hanya dikirim dua hal: **folder `htdocs` lewat FTP** dan **berkas `.sql` lewat phpMyAdmin**.

Alat bantu ada di [`deploy/infinityfree`](../../deploy/infinityfree):

| Berkas | Fungsi |
|---|---|
| `buat-paket.ps1` | Membuat folder `htdocs` siap upload dari kode yang sudah di-commit. Composer dijalankan tanpa paket dev, lalu batasan InfinityFree diperiksa. |
| `ekspor-db.ps1` | Mengekspor database MySQL laptop menjadi `.sql` yang aman diimpor lewat phpMyAdmin (tanpa `LOCK TABLES`). |
| `env-infinityfree.example` | Templat `.env` untuk server. |
| `templat/` | `index.php`, `.htaccess`, dan `cek-server.php` khusus InfinityFree. |

Hasil kedua skrip disimpan di `deploy/infinityfree/build/`. Folder itu di-ignore git karena berisi data dan sandi. **Jangan di-commit dan jangan dibagikan.**

## Risiko InfinityFree dan solusinya

| Risiko | Solusi yang sudah disiapkan |
|---|---|
| Tanpa SSH, jadi `composer` dan `artisan` tidak bisa dijalankan di server | `buat-paket.ps1` menyertakan `vendor`. Struktur tabel dan akun dibuat di laptop lalu diimpor lewat phpMyAdmin (Langkah 1 dan 5). |
| `.env` atau kode bisa terbuka dari browser karena semuanya berada di `htdocs` | Kode berada di `htdocs/laravel` dan dikunci dua lapis `.htaccess`. Sudah diuji: `/laravel/.env`, `vendor`, log, dan `/.htaccess` menjawab **403**. |
| Berkas PHP/JS lebih dari 1 MB dihapus otomatis, dan batas sekitar 30.000 file | Skrip memeriksa sebelum upload. Hasil saat ini: ±7.900 file+folder, tidak ada berkas PHP/JS di atas 1 MB. |
| Batas 50.000 hit per hari (gambar, CSS, dan JS ikut dihitung) | `.htaccess` membuat browser menyimpan aset selama 7 hari, sehingga kunjungan berikutnya jauh lebih hemat. |
| HTTPS lewat proxy membuat tautan formulir menjadi `http://` | `index.php` membaca `X-Forwarded-Proto`. Sudah diuji: formulir mengarah ke `https://`. |
| Tidak ada backup otomatis | Backup mingguan manual (bagian [Backup](#backup-wajib-setiap-minggu)). |
| Tidak ada cron | Fitur yang aktif saat ini tidak memakai cron. |
| Ekspor PDF/Excel rekap dibatasi CPU server | Ekspor per kelas atau per bulan. Jika gagal, ulangi di luar jam sibuk. Uji ekspor di hari pertama. |
| Membuat akun, kelas, siswa, atau penugasan guru tidak bisa lewat terminal server | Pakai menu **Akun pengguna** dan **Data kelas** (termasuk impor Excel) di panel operator. Hanya `migrate` yang masih memakai prosedur *salin–ubah–kembalikan* (bagian [Tugas akun](#tugas-akun-izin-dan-csv-selama-uji-coba)). |
| Situs yang lama sepi bisa dinonaktifkan InfinityFree | Selama uji coba situs dipakai setiap hari. Setelah uji coba selesai, backup terakhir lalu pindahkan ke hosting berbayar. |
| **Login dibatasi 6 percobaan per menit per IP.** Di sekolah semua guru memakai Wi-Fi yang sama (satu IP), sehingga login serentak pagi hari bisa tertahan. | **Perlu keputusan Khaidir** sebelum uji coba: batasi per IP + email, atau naikkan batas per IP. Sementara itu, minta guru login bergiliran atau memakai data seluler. |

## Langkah 0 — Siapkan akun InfinityFree (Syahlan)

1. Daftar di infinityfree.com, lalu **Create Account**. Pilih subdomain gratis, misalnya `sman9takalar.infinityfreeapp.com`.
2. Di **Control Panel**, buka **PHP Version** (atau *Alter PHP Config*). Pilih **8.3 atau lebih baru**. Aplikasi butuh minimal 8.2.
3. Di **MySQL Databases**, buat database, misalnya `sman9`. Jika ada pilihan jenis, pilih **MariaDB** karena paling dekat dengan XAMPP. Catat empat nilai dari halaman itu: **MySQL Hostname** (`sqlXXX.infinityfree.com`), **Database Name** (`if0_..._sman9`), **Username** (`if0_...`), dan **Password** (sandi akun hosting).
4. Pasang **FileZilla**. Data FTP ada di menu **FTP Details** pada client area.
5. Di **SSL Certificates**, minta sertifikat gratis untuk subdomain. Prosesnya bisa memakan waktu, jadi lanjutkan langkah lain sambil menunggu.

## Langkah 1 — Siapkan database awal di laptop (Syahlan + Khaidir)

Gunakan database **terpisah** dari database dev agar data latihan tidak ikut ke server. Jalankan di PowerShell. Ganti `sman9_dev` dengan nama user MySQL lokal Anda.

```powershell
C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE sman9takalar_deploy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON sman9takalar_deploy.* TO 'sman9_dev'@'127.0.0.1'; GRANT ALL ON sman9takalar_deploy.* TO 'sman9_dev'@'localhost'; FLUSH PRIVILEGES;"

cd portal
$env:DB_DATABASE = 'sman9takalar_deploy'   # hanya berlaku di jendela PowerShell ini
php artisan migrate --force
php artisan operator:create                # akun operator sekolah, sandi minimal 12 karakter
```

Jika akun guru sudah perlu disiapkan, lanjutkan di jendela yang sama sesuai [setup-guru.md](../backend-khaidir/setup-guru.md): `php artisan attendance:account`, `php artisan attendance:permission grant ID`, `php artisan attendance:setup berkas.csv --dry-run`, lalu `--apply`.

Tutup jendela PowerShell setelah selesai agar `DB_DATABASE` kembali ke database dev.

Ekspor ke berkas `.sql`:

```powershell
powershell -ExecutionPolicy Bypass -File deploy\infinityfree\ekspor-db.ps1 -Database sman9takalar_deploy -User sman9_dev
```

Hasilnya ada di `deploy\infinityfree\build\sql\`.

## Langkah 2 — Buat paket upload (Syahlan, boleh dibantu Yahya)

Pastikan perubahan sudah di-commit dan `git pull` sudah dijalankan. Lalu, dari root repo:

```powershell
powershell -ExecutionPolicy Bypass -File deploy\infinityfree\buat-paket.ps1 -BuatAppKey -SertakanCek
```

- Hasilnya ada di `deploy\infinityfree\build\htdocs\`.
- Skrip mencetak **APP_KEY** baru. Simpan di tempat aman yang hanya bisa diakses tim deploy. Kunci ini **dipakai terus** selama situs berjalan. Jangan diganti saat update, karena semua sesi login akan rusak.
- Jika skrip menulis `GAGAL`, jangan upload. Laporkan pesannya ke Yahya.

## Langkah 3 — Upload lewat FTP (Syahlan)

1. Buka FileZilla dan sambungkan dengan data FTP.
2. Masuk ke folder **`htdocs`** di server. Hapus berkas bawaan seperti `index2.html`.
3. Upload **seluruh isi** `build\htdocs\` (bukan foldernya) ke `htdocs`. Hasilnya: `htdocs/index.php`, `htdocs/.htaccess`, `htdocs/site/`, `htdocs/admin/`, `htdocs/guru/`, dan `htdocs/laravel/`.
4. Upload pertama memakan waktu sekitar 20–40 menit. Jika ada berkas gagal, buka tab *Failed transfers* lalu ulangi.

## Langkah 4 — Buat `.env` di server (Syahlan)

1. Salin [`env-infinityfree.example`](../../deploy/infinityfree/env-infinityfree.example) ke tempat aman di laptop, di luar repo, dengan nama `.env`.
2. Isi `APP_KEY` (dari Langkah 2), `APP_URL` (alamat subdomain), serta `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` (dari Langkah 0).
3. Upload berkas itu ke **`htdocs/laravel/.env`**.

## Langkah 5 — Impor database (Syahlan)

1. Di Control Panel, buka **MySQL Databases**, lalu klik **phpMyAdmin** di database tadi.
2. Buka tab **Import**, pilih berkas `.sql` dari Langkah 1, lalu klik **Go**.
3. Pastikan tabel `users`, `publications`, `migrations`, dan tabel absensi sudah muncul.

## Langkah 6 — Periksa (Syahlan, lalu demo bersama Yahya)

1. Buka `https://alamat-anda/cek-server.php`. Semua baris harus `[OK]`.
2. **Hapus `cek-server.php` dari `htdocs`** lewat FileZilla.
3. Buka `https://alamat-anda/laravel/.env`. Hasilnya **harus 403/Forbidden**. Jika isi `.env` tampil, segera hapus `.env` dari server dan hubungi Yahya.
4. Jalankan lima langkah demo Pengumuman dari [demo-T024.md](../backend-khaidir/demo-T024.md): draf 404 untuk publik, terbit 200, edit tampil, tarik 404, hapus 404.
5. Coba dari HP dengan data seluler, lalu login guru dan uji **ekspor PDF dan Excel** satu kali.

## Langkah 7 — Aktifkan HTTPS penuh (setelah SSL aktif)

1. Pastikan `https://alamat-anda` terbuka tanpa peringatan.
2. Di `htdocs/laravel/.env`, isi `APP_URL=https://...` dan `SESSION_SECURE_COOKIE=true`.
3. Di `htdocs/.htaccess`, hapus tanda `#` pada tiga baris pengalihan HTTPS.
4. Buka lagi versi `http://`. Browser harus pindah otomatis ke `https://`. Jika halaman berputar terus (*redirect loop*), kembalikan tanda `#`.

## Backup (wajib setiap minggu)

**Penanggung jawab: Syahlan.** Jadwal: setiap Jumat sore, dan **selalu** sebelum update atau impor.

1. Buka phpMyAdmin InfinityFree, tab **Export**, cara **Quick**, format **SQL**, lalu klik **Go**.
2. Simpan berkas dengan nama tanggal, misalnya `backup-2026-12-11.sql`, di folder Google Drive tim yang **hanya dibagikan ke anggota tim**.
3. Simpan minimal 4 backup terakhir.

**Memulihkan backup:** di phpMyAdmin, buka tab **Import** dan pilih berkas backup. Isi database dikembalikan ke saat backup dibuat. Data yang masuk setelah itu akan hilang.

## Update kode selama uji coba

**Konten** (Pengumuman, Berita, Agenda) dan **absensi** tidak perlu update. Cukup kelola lewat panel admin dan panel guru.

Untuk **perubahan tampilan atau fitur**:

1. Yahya atau Khaidir push ke GitHub. Syahlan menjalankan `git pull`.
2. Backup database (lihat [Backup](#backup-wajib-setiap-minggu)).
3. Buat paket **tanpa** `-BuatAppKey`:
   ```powershell
   powershell -ExecutionPolicy Bypass -File deploy\infinityfree\buat-paket.ps1
   ```
4. Upload isi `build\htdocs\` ke `htdocs`, lalu pilih *Overwrite*. Paket tidak berisi `.env`, sesi, atau log, jadi semuanya di server aman.
   - Jika `portal/composer.lock` tidak berubah sejak upload sebelumnya, folder `laravel/vendor` boleh dilewati agar lebih cepat.
   - Untuk perubahan kecil, unggah berkas yang berubah saja lewat FTP. Kata sandi hosting diminta saat skrip berjalan:
     ```powershell
     powershell -ExecutionPolicy Bypass -File deploy\infinityfree\unggah-ftp.ps1 -Berkas routes\web.php, public\admin\admin.css
     ```
     Path ditulis relatif terhadap `portal\`. Berkas `public\...` masuk ke `htdocs/...`, sisanya ke `htdocs/laravel/...`.
5. **Jika ada migration baru** (ada berkas baru di `portal/database/migrations`), Khaidir menjalankan prosedur *salin–ubah–kembalikan* di bawah dengan langkah `php artisan migrate --force`. Lakukan sebelum atau bersamaan dengan upload kode.
6. Buka situs dan uji ulang halaman yang berubah.

Lakukan update **di luar jam sekolah**.

## Isi situs publik (Beranda, Profil, Kontak, Penerimaan)

**Tidak perlu update kode untuk mengganti isi halaman.** Operator membuka menu **Situs publik** di panel, mengisi angka Beranda, sejarah, visi–misi, kepala sekolah, NPSN, alamat, telepon, email, peta, jadwal, dan persyaratan penerimaan, lalu klik **Simpan perubahan**. Saat operator login, situs publik menampilkan bar kuning **Mode operator** dengan tombol **Ubah halaman ini**.

Isian disimpan di `htdocs/laravel/storage/app/site-settings.json`, bukan di database.

- Folder `storage/app` harus bisa ditulis. Jika muncul pesan *server tidak bisa menulis berkas pengaturan*, periksa izin folder itu di File Manager (`755`).
- **Jangan menimpa atau menghapus** berkas ini saat update. Paket upload tidak berisi berkas ini.
- Ikut sertakan berkas ini dalam backup mingguan: unduh lewat File Manager bersama dump SQL.

**Uji setelah upload (Arfan):**

1. Masuk sebagai operator, buka **Situs publik**, isi bagian Kontak, lalu klik **Simpan perubahan**. Harus muncul pesan hijau *Isi situs publik disimpan*.
2. Buka `/kontak` di jendela penyamaran (tanpa login). Data baru harus tampil, dan bar kuning tidak muncul.
3. Isi NPSN dengan `12ab` lalu simpan. Harus ditolak dengan pesan *NPSN terdiri dari 8 angka*.
4. Masuk sebagai guru lewat `/guru/login`, lalu buka `/admin/situs`. Harus muncul halaman 403, dan bar kuning tidak tampil di `/profil`.
5. Sebagai operator, buka detail sebuah pengumuman dan klik **Ubah halaman ini**. Harus terbuka form edit pengumuman itu.

Kelima langkah ini sudah lulus di laptop (uji browser otomatis, 5 Desember 2026).

## Tugas akun, izin, dan CSV selama uji coba

**Membuat akun operator atau guru tidak perlu laptop.** Masuk sebagai operator, buka menu **Akun pengguna** → **Tambah akun**, isi nama, email, dan kata sandi, lalu centang peran **Operator** dan/atau **Guru**. Akun langsung tersimpan di database server.

**Lupa kata sandi.** Halaman masuk punya tautan **Lupa kata sandi?** yang meminta pengguna menghubungi operator, karena InfinityFree gratis tidak dapat mengirim email. Operator membuka **Akun pengguna** → **Atur ulang sandi** pada akun yang bersangkutan, lalu memberikan sandi baru secara langsung. Sandi lama langsung tidak berlaku dan perangkat lain yang sedang masuk akan dikeluarkan. Jika operator satu-satunya yang lupa, Khaidir membuat hash baru dan menjalankan `UPDATE users SET password='<hash bcrypt>', remember_token=NULL WHERE email='...';` di tab SQL phpMyAdmin.

**Kelas, siswa, mapel, dan penugasan guru juga tidak perlu laptop.** Buka menu **Data kelas**:
- **Tambah kelas** lalu klik kelasnya untuk menambah siswa atau menugaskan guru. Guru langsung melihat kelas itu di halaman absensinya.
- **Impor dari Excel** untuk mengisi banyak data sekaligus. Unduh templat, isi lembar *Siswa* (Nama siswa, Kelas, NIS), *Guru* (Email guru, Kelas), dan *Mapel*, lalu unggah. Kelas baru dibuat otomatis. Akun guru harus sudah dibuat di **Akun pengguna**. Jika satu baris salah, tidak ada yang disimpan dan halaman menyebut baris mana yang perlu diperbaiki. Jika server menolak `.xlsx`, simpan berkas sebagai **CSV** dari Excel lalu unggah lembar per lembar.
- **Mata pelajaran** untuk menambah, menonaktifkan, atau mengaktifkan mapel.

Perintah `migrate` (perubahan struktur tabel) tetap tidak dapat dijalankan di InfinityFree. Gunakan prosedur **salin–ubah–kembalikan** di bawah pada **malam hari**, saat tidak ada guru yang absen. Data yang masuk di antara langkah 1 dan 5 akan tertimpa.

1. **Salin:** phpMyAdmin InfinityFree → Export (Quick, SQL). Berkas ini sekaligus menjadi backup.
2. **Pulihkan di laptop:**
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -uroot -e "DROP DATABASE IF EXISTS sman9takalar_deploy; CREATE DATABASE sman9takalar_deploy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON sman9takalar_deploy.* TO 'sman9_dev'@'127.0.0.1'; GRANT ALL ON sman9takalar_deploy.* TO 'sman9_dev'@'localhost'; FLUSH PRIVILEGES;"
   cmd /c "C:\xampp\mysql\bin\mysql.exe -uroot sman9takalar_deploy < C:\lokasi\backup-server.sql"
   ```
3. **Ubah:** buka jendela PowerShell baru, lalu jalankan:
   ```powershell
   cd portal
   $env:DB_DATABASE = 'sman9takalar_deploy'
   php artisan attendance:account   # atau perintah lain yang dibutuhkan
   ```
4. **Ekspor:** `powershell -ExecutionPolicy Bypass -File deploy\infinityfree\ekspor-db.ps1 -Database sman9takalar_deploy -User sman9_dev`
5. **Kembalikan:** phpMyAdmin InfinityFree → Import berkas dari langkah 4. Tabel lama diganti otomatis.
6. Uji login akun yang diubah.

Jika impor di laptop gagal karena perbedaan versi MySQL (pesan `Unknown collation` atau sintaks `/*!80000`), laporkan ke Khaidir. Jangan mengimpor ulang ke server sebelum masalahnya jelas.

## Jika ada masalah

| Gejala | Yang diperiksa |
|---|---|
| Halaman putih atau "Server Error" | Unduh `htdocs/laravel/storage/logs/laravel-TANGGAL.log` lewat FileZilla dan kirim ke Khaidir. **Jangan** mengaktifkan `APP_DEBUG=true` di server publik. |
| "Error establishing database" atau SQLSTATE | Cocokkan `DB_*` di `.env` dengan halaman MySQL Databases. |
| Login selalu kembali ke halaman login | `SESSION_SECURE_COOKIE=true` padahal situs dibuka lewat `http://`. Buka lewat `https://` atau set `false`. |
| Tampilan tanpa gaya (CSS tidak muncul) | Pastikan folder `site`, `admin`, dan `guru` ada langsung di `htdocs`, bukan di `htdocs/htdocs`. |
| Situs tidak bisa dibuka seharian | Kemungkinan batas hit harian tercapai. Cek statistik di Control Panel dan tunggu reset. |

## Daftar centang sebelum diumumkan ke sekolah

- [ ] `cek-server.php` sudah dihapus dari server.
- [ ] `/laravel/.env` menjawab 403.
- [ ] HTTPS aktif dan `SESSION_SECURE_COOKIE=true`.
- [ ] Lima langkah demo Pengumuman lulus dari HP dengan data seluler.
- [ ] Login guru dan ekspor PDF/Excel berhasil.
- [ ] Backup pertama tersimpan di Drive tim.
- [ ] Keputusan batas login per IP sudah diambil Khaidir.
- [ ] `SITE_DEMO` sesuai kondisi data: `true` jika masih data demo.
