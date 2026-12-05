# Tugas terbaru Khaidir (backend) — per 5 Desember 2026

Dokumen ini menyerahkan fitur-fitur baru dari branch `frontend/yahya` kepada Khaidir untuk diperiksa dan dilanjutkan. Kerjakan berurutan dan centang setiap langkah yang sudah selesai.

## Status saat ini (5 Desember 2026)

- **Kode:** semua fitur di tabel bawah sudah ada di `frontend/yahya` sampai commit `b504a47`, dan 391 tes lulus.
- **Production (InfinityFree):** 30 berkas pembaruan sudah diunggah lewat FTP oleh Yahya (Syahlan = penanggung jawab deploy). Ini termasuk `routes/web.php`, `app/*`, view admin, `layouts/public`, CSS, dan JS admin. Halaman `/admin/login` di production sudah tampil normal.
- **Belum dilakukan di production:**
  - Atur ulang kata sandi akun operator `muhyahya1302@sman9.com` lewat phpMyAdmin. Berkas SQL-nya ada di laptop Yahya, di folder `deploy/infinityfree/build/rahasia/`, dan tidak di-commit. Minta ke Yahya bila perlu.
  - Uji lengkap di browser oleh Arfan.

**Urutan kerja Khaidir sekarang:**

1. Langkah 1: tarik kode dan jalankan tes.
2. Langkah 2: review aturan data dan putuskan hak akses `manage-school-data`.
3. Langkah 3 butir 5: **ekspor data kelas ke Excel**. Ini satu-satunya fitur yang belum dibuat.
4. Langkah 4: serahkan lewat PR.

Bantu juga Yahya menjalankan SQL reset sandi di phpMyAdmin bila diminta.

| Commit | Fitur | Menu di panel operator |
|---|---|---|
| `78d38df` | Operator membuat akun operator dan guru | **Akun pengguna → Tambah akun** |
| `818e1a3` | Operator mengatur ulang sandi dan halaman *Lupa kata sandi?* | **Akun pengguna → Atur ulang sandi**, `/lupa-kata-sandi` |
| `52d491f` | Kelas, siswa, mapel, penugasan guru, dan impor Excel/CSV | **Data kelas** |
| `356288b` | Ubah/hapus kelas, siswa, mapel, dan akun | **Data kelas → (kelas) → Pengaturan kelas / Ubah**, **Mata pelajaran → Ubah atau hapus**, **Akun pengguna → Ubah** |
| `f4f599a` | **Terbaru:** operator mengubah isi situs publik (Beranda, Profil, Kontak, Penerimaan) dan bar operator di situs publik | **Situs publik**; bar kuning *Mode operator* di atas situs saat operator login |

Fitur-fitur ini menggantikan perintah CLI `attendance:account`, `attendance:permission grant`, dan `attendance:setup` di hosting, karena InfinityFree tidak menyediakan terminal. Perintah CLI tetap ada untuk laptop.

## Langkah 1 — Ambil kode dan jalankan tes

```powershell
git fetch origin
git checkout frontend/yahya
git pull
cd portal
composer install
php artisan migrate        # tidak ada migration baru; harus "Nothing to migrate"
php vendor\bin\phpunit     # harus lulus semua (391 tes, sekitar 4 menit)
```

- [ ] Semua tes lulus di laptop Khaidir.

## Langkah 2 — Periksa aturan data (review kode)

Berkas yang perlu dibaca:

- `portal/app/Attendance/SchoolRoster.php` — aturan perubahan data:
  - Nama kelas unik tanpa membedakan huruf besar/kecil.
  - NIS dinormalkan ke `[0-9A-Z-]`, lalu disimpan sebagai `students.setup_key = NIS-<nis>`.
  - Siswa ber-NIS yang muncul di kelas lain dianggap **pindah kelas**: keanggotaan lama ditutup pada tanggal mulai − 1.
  - Mengeluarkan siswa atau mengakhiri penugasan: baris yang dimulai hari ini atau di masa depan **dihapus**; baris lama diberi `end_date` = kemarin supaya riwayat absensi tetap ada.
  - Penugasan guru hanya untuk akun yang punya izin `manage-attendance`.
- `portal/app/Attendance/SchoolDataImport.php` — impor `.xlsx`/`.xls`/`.csv`:
  - Jenis lembar dikenali dari judul kolomnya.
  - Semua baris divalidasi dulu, lalu disimpan dalam **satu transaksi**. Satu baris salah membatalkan seluruh impor.
  - Batas: 2000 baris, 10 kolom, berkas 2 MB.
- `portal/app/Http/Controllers/Admin/SchoolDataController.php` dan grup route `admin/kelas` di `portal/routes/web.php`.
- `portal/app/Http/Controllers/Admin/AccountController.php` serta Form Request `StoreAccountRequest` dan `ResetAccountPasswordRequest`.

Yang perlu diputuskan:

- [ ] **Hak akses.** Saat ini menu Akun pengguna dan Data kelas memakai gate `manage-publications`, jadi semua operator publikasi boleh mengelolanya. Dokumen T033 membedakan *operator publikasi* dan *operator penyiapan*. Putuskan apakah perlu izin terpisah (misalnya `manage-school-data` di `user_permissions`). Jika perlu, tambahkan gate dan tes `403`.
- [ ] **Isi situs publik** (`app/Support/SiteSettings.php`, `Admin/SiteSettingsController.php`, tes `AdminSiteSettingsTest.php`). Isian disimpan sebagai JSON di `storage/app/site-settings.json` (tanpa migration) dan menimpa `config('site.*')` saat aplikasi mulai. Periksa: validasi (NPSN 8 angka, URL hanya http/https), penulisan atomik, dan berkas JSON rusak yang diabaikan lalu dicatat di log. Putuskan apakah kelak dipindah ke tabel `settings`.
  - *Sudah direview 5 Desember 2026:* validasi, penulisan atomik, dan JSON rusak sudah benar. Ditemukan dan diperbaiki satu bug: saat database putus, operator yang masih login mendapat error 500 di halaman publik dan halaman pemeliharaan, karena bar operator mencari akun ke database. Sekarang pengecekan dibungkus `rescue()` sehingga bar disembunyikan dan halaman tetap tampil (tes `DatabaseOutageTest::test_operator_session_during_outage_still_gets_public_and_maintenance_pages`). Yang masih perlu diputuskan Khaidir hanya soal tabel `settings`.
- [ ] **Cek ekstensi `zip` di server.** `.xlsx` membutuhkan `ZipArchive`. Bersama Syahlan, unggah satu `.xlsx` kecil di menu Impor. Jika muncul pesan "simpan sebagai CSV", catat bahwa server hanya mendukung CSV.

## Langkah 3 — Lengkapi fitur yang belum ada

**Update 4 Desember 2026 (commit `356288b`):** butir 1–4 sudah dibuat (tampilan + backend + tes). Tugas Khaidir untuk butir itu sekarang **review**, bukan membuat ulang. Periksa aturan di `SchoolRoster.php` (`renameClass`, `deleteClass`, `updateStudent`, `deleteStudent`, `renameSubject`, `deleteSubject`, `endTeacherAssignments`) dan `AccountController.php` (`update`, `destroy`, `guardOperatorRemoval`). Tesnya ada di `AdminSchoolDataTest.php` dan `AdminAccountTest.php`.

1. [x] **Ganti nama kelas** (`PATCH admin/kelas/{id}`), unik tanpa membedakan huruf besar/kecil. — review
2. [x] **Hapus kelas** (`DELETE admin/kelas/{id}`). Ditolak jika kelas punya jadwal atau pertemuan absensi. Jika tidak, keanggotaan dan penugasan guru ikut dihapus, lalu siswa yang tidak lagi punya kelas maupun riwayat absensi juga dihapus. — review: apakah aturan ini sudah sesuai kebutuhan sekolah?
3. [x] **Edit nama dan NIS siswa** (`admin/kelas/{id}/siswa/{membership}`), plus **hapus permanen** siswa yang salah input (ditolak jika sudah punya riwayat absensi; untuk itu pakai "Keluarkan"). — review
4. [x] **Ubah nama/email/peran akun** (`admin/akun/{id}/ubah`) dan **hapus akun** tanpa riwayat. Tidak bisa mencabut operator dari diri sendiri atau operator terakhir. Mencabut peran Guru mengakhiri semua penugasan kelasnya. Akun yang punya konten/jadwal/absensi tidak bisa dihapus. Belum ada kolom "nonaktif"; cara sementara: cabut peran dan atur ulang sandinya. — review; putuskan apakah perlu kolom `is_active` (butuh migration manual).
5. [ ] **Ekspor data kelas ke Excel**, dengan format yang sama seperti templat impor, supaya data bisa diperbaiki lalu diimpor ulang. — **masih perlu dikerjakan (tugas utama Khaidir sekarang).**
   - Acuan format: `SchoolDataController::template()`. Lembar `Siswa` (Nama siswa, Kelas, NIS), `Guru` (Email guru, Kelas), dan `Mapel` (Mata pelajaran). Kolom NIS diformat teks (`@`) agar angka 0 di depan tidak hilang.
   - Route usulan: `GET admin/kelas/impor/ekspor`, nama `admin.kelas.export`. Taruh di grup `kelas` di `routes/web.php` (dekat route `impor/templat`) supaya gate-nya sama dengan impor.
   - Isi data:
     - Hanya keanggotaan dan penugasan guru yang masih aktif (`end_date` kosong atau ≥ hari ini).
     - Mapel diisi yang aktif saja.
     - Urutkan per kelas lalu nama.
   - Ambil data lewat metode baru di `SchoolRoster` (misalnya `exportRows()`), bukan query di controller. Hasilnya dialirkan dengan `streamDownload` seperti templat, dengan header `Cache-Control: private, no-store`.
   - Tes di `AdminSchoolDataTest.php`:
     - Guru tanpa izin operator mendapat `403`.
     - Berkas hasil ekspor bisa diimpor ulang tanpa error dan tanpa menambah data ganda.
     - NIS berawalan 0 tetap utuh.
   - Tampilan (bagian Yahya): tambahkan tombol **Unduh data kelas (Excel)** di halaman Impor dan daftar kelas. Khaidir boleh menambahkan tombolnya sendiri dengan pola `<x-admin.icon name="..."/>` yang sudah ada.
   - Tidak perlu migration. Setelah selesai, Syahlan cukup mengunggah berkas yang berubah ke hosting.
6. [x] **Ganti nama dan hapus mapel** (`PUT/DELETE admin/kelas/mapel/{id}`). Mapel yang sudah dipakai jadwal tidak bisa dihapus; nonaktifkan saja. — review

Aturan kerja:

- Simpan logika di `app/Attendance/SchoolRoster.php`, bukan di controller. Bungkus setiap perubahan dengan `DB::transaction` dan lempar `DomainException` untuk pesan ke pengguna.
- Jangan membuat migration baru kecuali sangat perlu. InfinityFree tidak bisa menjalankan `migrate`, sehingga setiap migration harus dipasang lewat prosedur salin–ubah–kembalikan di `docs/deploy-syahlan/infinityfree.md`.
- Jalankan seluruh tes sebelum push.

## Langkah 4 — Serahkan

- [ ] Kerjakan di branch `backend/khaidir`, lalu ajukan PR ke `frontend/yahya`. Jangan force-push ke branch rekan.
- [ ] Tulis daftar file yang berubah di deskripsi PR agar Syahlan bisa membuat paket upload.
- [ ] Beri tahu Arfan bagian yang perlu diuji ulang.

## Yang tidak boleh di-commit

`.env`, folder `vendor`, dump database, folder `deploy/infinityfree/build/` (termasuk `rahasia/`), data siswa asli, dan kata sandi.
