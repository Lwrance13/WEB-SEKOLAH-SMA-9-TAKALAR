# T030 — Laporan MVP publikasi sekolah

Pada 2 Desember 2026, operator menerbitkan satu Pengumuman dari panel Laravel. Pengunjung tanpa login tetap bisa membaca URL yang sama setelah aplikasi dimulai ulang. Saat operator menarik atau menghapusnya, URL itu kembali memberi **HTTP 404**. [Geladi T024](demo-T024.md) mencatat hasil dari dua sesi Chrome dan satu koneksi MySQL terpisah.

**Versi bukti:** `8228ffd` adalah **commit dasar** branch `backend/khaidir`, **bukan commit yang memuat seluruh perubahan**. Semua hasil di bawah berasal dari pengujian lokal dengan perubahan di atas basis itu, bukan dari pengujian ulang saat menyusun T030. Bukti hanya memakai data fiktif, tanpa data pribadi sekolah, kredensial, token sesi, atau dump database.

## ERD dan skema MySQL

Sumber: [migration users](../../portal/database/migrations/2026_12_02_000001_create_users_table.php), [migration publications](../../portal/database/migrations/2026_12_02_000002_create_publications_table.php), serta relasi pada model [User](../../portal/app/Models/User.php) dan [Publication](../../portal/app/Models/Publication.php). Pengumuman, Berita, dan Agenda memakai **satu tabel**, bukan tiga.

```mermaid
erDiagram
    users ||--o{ publications : menulis
```

Setiap publikasi wajib merujuk tepat satu penulis; satu pengguna boleh belum menulis apa pun. Tabel berikut menyebut default yang ditetapkan migration; `—` berarti tidak ada default eksplisit. Kolom bertanda **Ya** boleh bernilai `NULL`.

| Tabel | Kolom | Tipe MySQL | Boleh NULL | Default / kunci |
|---|---|---|---|---|
| `users` | `id` | `BIGINT UNSIGNED` | Tidak | PK, `AUTO_INCREMENT` |
| `users` | `name`, `password` | `VARCHAR(255)` masing-masing | Tidak | —; model menyimpan sandi sebagai hash |
| `users` | `email` | `VARCHAR(255)` | Tidak | —; `UNIQUE (email)` |
| `users` | `is_operator` | `TINYINT(1)` | Tidak | `0` (false) |
| `users` | `remember_token` | `VARCHAR(100)` | Ya | `NULL` |
| `users`, `publications` | `created_at`, `updated_at` | `TIMESTAMP` masing-masing | Ya | `NULL`; diisi Eloquent |
| `publications` | `id` | `BIGINT UNSIGNED` | Tidak | PK, `AUTO_INCREMENT` |
| `publications` | `author_id` | `BIGINT UNSIGNED` | Tidak | —; FK berindeks ke `users.id`, `ON DELETE RESTRICT` |
| `publications` | `type` | `ENUM('news','announcement','event')` | Tidak | — |
| `publications` | `title` | `VARCHAR(160)` | Tidak | — |
| `publications` | `slug` | `VARCHAR(255)` | Tidak | —; unik **per jenis**, bukan sendiri |
| `publications` | `body` | `LONGTEXT` | Tidak | — |
| `publications` | `status` | `ENUM('draft','published')` | Tidak | `'draft'` |
| `publications` | `published_at` | `DATETIME` | Ya | `NULL` |
| `publications` | `event_date` | `DATE` | Ya | `NULL` |
| `publications` | `location` | `VARCHAR(160)` | Ya | `NULL` |

Indeks gabungan `publications`: **`UNIQUE (type, slug)`**, `INDEX (type, status, published_at)` dan `INDEX (type, status, event_date)`. Walau skema mengizinkan `event_date = NULL`, [validasi form](../../portal/app/Http/Requests/PublicationContentRequest.php) mewajibkan tanggal saat menambah atau mengedit Agenda, termasuk draf. Lokasi opsional; kedua bidang diabaikan untuk jenis lain.

## Siapa boleh melakukan apa?

| Peran / sesi | Situs publik | Panel, termasuk draf | Buat, edit, terbitkan, tarik, hapus | Absensi |
|---|---|---|---|---|
| Tamu | Halaman statis dan konten terbit | HTML → 302 ke login; JSON → 401 | Ditolak; tidak ada perubahan | Tidak |
| Akun tanpa izin (`is_operator = false`) | Sama seperti tamu | Login operator ditolak; bila sudah bersesi, panel → 403 | Ditolak, termasuk segera setelah izin dicabut | Tidak |
| Operator bersesi (`is_operator = true`) | Sama seperti tamu; draf tetap 404 di URL publik | Boleh melihat semua jenis dan status | Boleh, termasuk konten operator lain; penulis asal tetap | Tidak |

[Rute](../../portal/routes/web.php) memeriksa `auth:web` dan [gate `manage-publications`](../../portal/app/Providers/AppServiceProvider.php) pada sembilan rute panel. Tidak ada registrasi publik atau peran guru aktif untuk absensi pada MVP ini. Rute/pratinjau guru bukan bukti backend absensi.

## Alur status pada satu ID

- **Buat:** operator memilih `draft` (`published_at = NULL`) atau langsung `published` (waktu server). [Aksi pembuatan](../../portal/app/Actions/CreatePublication.php) mengambil penulis dari sesi operator dan membuat slug dari judul.
- **Edit:** status tidak berubah. Judul/isi dan, khusus Agenda, tanggal/lokasi boleh berubah; ID, penulis, jenis, slug, dan `published_at` tetap. Kirim ulang edit yang identik tidak menulis ulang baris, termasuk `updated_at`.
- **Terbitkan / tarik:** `draft → published` mengisi waktu server; `published → draft` mengosongkannya. Terbitkan saat sudah terbit atau tarik saat sudah draf tidak mengubah baris. Terbitkan **setelah ditarik** memberi waktu baru pada ID dan slug lama.
- **Hapus:** membuka konfirmasi atau memilih **Batal** tidak mengubah data. Konfirmasi dengan `DELETE` menghapus baris draf maupun terbit; “terhapus” bukan nilai `status`. Lihat [controller publikasi](../../portal/app/Http/Controllers/Admin/PublicationController.php).

## Hasil uji yang tercatat

Pada baris T024, **A** adalah operator, **B** pengunjung tanpa login. Objeknya ID **`1560`**, slug **`demo-jadwal-layanan-perpustakaan`**; semua jam T024 adalah **WITA, 2 Desember 2026**. Kolom *commit* menunjukkan basis, bukan revisi penyerahan. [Rekap pengujian](batch-report.yaml) mencatat hasil per tahap, termasuk tes skema pada MySQL 8.4.3.

| skenario | prasyarat | langkah | hasil harapan | hasil aktual | bukti | commit |
|---|---|---|---|---|---|---|
| Penulis wajib dan terlindungi | Skema MySQL terpasang | Simpan dengan penulis yang tidak ada; coba hapus penulis yang masih dirujuk | Kedua tindakan ditolak | MySQL memberi 1452 dan 1451; publikasi milik penulis tetap ada | [Tes skema T010](../../portal/tests/Feature/PublicationSchemaTest.php) | `8228ffd` (basis) |
| Tamu mencoba menulis | B belum login; daftar kosong | Buka panel lalu kirim form simpan | Dialihkan ke login, tanpa membuat baris | 18:17:32: kedua permintaan HTML mendapat 302; tetap 0 publikasi | [T024](demo-T024.md) | `8228ffd` (basis) |
| Izin dicabut saat sesi aktif | Operator sudah login; ada draf | Cabut izin, lalu buka panel dan coba terbitkan | Permintaan berikutnya ditolak | GET dan PATCH mendapat 403; seluruh atribut draf tetap | [T016](../../portal/tests/Feature/AdminAccessTest.php) | `8228ffd` (basis) |
| CSRF pada form lama | Operator membuka dua tab di Chrome | Kirim form publikasi dengan token salah; keluar, lalu kirim form dari tab lama | Form ditolak tanpa perubahan | Kedua kiriman mendapat 419; panel setelah logout mengarah ke login (302) | [T015, uji Chrome](batch-report.yaml) | `8228ffd` (basis) |
| Draf tidak bocor | A sudah login; B memeriksa situs publik | A simpan isi 09.00 sebagai draf; B buka daftar dan detail | Tersimpan, tidak terbaca publik | 18:17:34–35: ID 1560, `draft`, waktu terbit `NULL`; tidak ada di Beranda/daftar, detail 404 | [T024](demo-T024.md) · [detail draf](bukti-T024/01-draf.png) | `8228ffd` (basis) |
| Terbit pertama | Draf 1560 tersedia | A terbitkan; B muat ulang | URL bisa dibaca tanpa login | ID dan slug tetap; `published_at = 18:17:36`; muncul di Beranda/daftar, detail 200 berisi 09.00 | [T024](demo-T024.md) · [detail terbit](bukti-T024/02-sebelum-restart.png) | `8228ffd` (basis) |
| Persistensi setelah restart | Publikasi terbit; MySQL tetap hidup | Mulai ulang Artisan saja; B buka URL yang sama | Isi dan identitas bertahan tanpa seeding | 18:17:38–41: port sempat tertutup; proses HTTP berganti, seluruh kolom identik, detail 200 berisi 09.00 | [T024](demo-T024.md) · [sesudah restart](bukti-T024/03-sesudah-restart.png) | `8228ffd` (basis) |
| Edit saat terbit | URL 1560 sudah dibuka B | A ubah isi 09.00 menjadi 10.00; B muat ulang | Isi baru pada URL dan waktu terbit lama | 18:17:43: detail 200 berisi 10.00; slug tetap, waktu terbit tetap 18:17:36 | [T024](demo-T024.md) · [sesudah edit](bukti-T024/04-sesudah-edit.png) | `8228ffd` (basis) |
| Permintaan berulang | Draf atau konten terbit tersimpan | Ulangi edit identik; uji terbit dua kali dan tarik dua kali | Pengulangan tidak menggeser waktu atau menambah baris | Seluruh kolom sama sebelum/sesudah tiap pengulangan, termasuk `updated_at`; tidak ada duplikat | [Tes pembaruan T019](../../portal/tests/Feature/PublicationUpdateTest.php) | `8228ffd` (basis) |
| Tarik ke draf | ID 1560 terbit | A tarik; B buka URL lama | Data tetap tersimpan, tetapi tidak lagi publik | 18:17:45: ID dan isi 10.00 tetap, `published_at = NULL`; hilang dari Beranda/daftar, detail 404 | [T024](demo-T024.md) | `8228ffd` (basis) |
| Terbit ulang dan batal hapus | ID 1560 sudah ditarik | A terbitkan lagi, buka konfirmasi lalu batalkan | Waktu terbit baru; batal tidak menghapus | Waktu terbit baru 18:17:45 pada ID/slug lama; sesudah Batal seluruh kolom tetap, detail 200 berisi 10.00 | [T024](demo-T024.md) | `8228ffd` (basis) |
| Hapus lalu keluar | ID 1560 kembali terbit | A konfirmasi hapus; B buka detail; A keluar dan buka panel | URL lama 404; sesi lama tidak bisa membuka panel | 18:17:50: 0 publikasi, detail 404. 18:17:52: panel mengarah ke login (302) | [T024](demo-T024.md) · [sesudah hapus](bukti-T024/05-setelah-hapus.png) | `8228ffd` (basis) |
| Berita dan Pengumuman berslug sama | Dua jenis memakai slug yang sama | Jalankan siklus Berita; periksa kedua URL | Setiap URL hanya menampilkan jenisnya | Detail Berita: 404 → 200 → 200 → 404 → 200 → 404; Pengumuman tetap 200 dengan isi semula | [T025](batch-report.yaml) | `8228ffd` (basis) |
| Agenda tanpa tanggal | Operator; JavaScript mati; ada 25 publikasi | Kirim form tambah Agenda tanpa tanggal | Kembali ke form, tanpa menulis ke MySQL | Pesan tanggal wajib tampil; jenis, judul, isi, lokasi tetap terisi; seluruh 25 baris identik | [Integrasi T028](integrasi-T028.md) | `8228ffd` (basis) |
| Agenda melewati tengah malam | Agenda hari ini sudah terbit | Bandingkan Beranda, daftar dan detail sebelum/sesudah 00.00 WITA | Agenda lampau keluar dari ringkasan/daftar, bukan ditarik | Setelah pergantian hari, Agenda hilang dari kedua tampilan; detailnya tetap 200 | [Tes Agenda T026](../../portal/tests/Feature/AgendaPublicationTest.php) | `8228ffd` (basis) |

**Batas verifikasi.** Sesudah T024, suite penuh lulus **88 tes / 1.252 asersi**; sesudah T025, **91 / 1.361**. T026–T028 memakai pemeriksaan terarah, bukan pengulangan suite penuh. Empat skrip preview lulus terpisah; respons tulis 501 di preview bukan bukti persistensi. Uji bersama Yahya (T028), percobaan dari clone bersih oleh rekan (T029), dan uji HTTPS dari perangkat lain di staging bersama Syahlan (T032) belum tercatat lulus.