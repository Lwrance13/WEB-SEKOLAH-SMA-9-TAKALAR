# Tugas terbaru Khaidir (backend) — per 4 Desember 2026

Dokumen ini menyerahkan tiga fitur baru dari branch `frontend/yahya` kepada Khaidir untuk diperiksa dan dilanjutkan. Kerjakan berurutan dan centang setiap langkah yang sudah selesai.

| Commit | Fitur | Menu di panel operator |
|---|---|---|
| `78d38df` | Operator membuat akun operator dan guru | **Akun pengguna → Tambah akun** |
| `818e1a3` | Operator mengatur ulang sandi dan halaman *Lupa kata sandi?* | **Akun pengguna → Atur ulang sandi**, `/lupa-kata-sandi` |
| `52d491f` | Kelas, siswa, mapel, penugasan guru, dan impor Excel/CSV | **Data kelas** |

Ketiga fitur ini menggantikan perintah CLI `attendance:account`, `attendance:permission grant`, dan `attendance:setup` di hosting, karena InfinityFree tidak menyediakan terminal. Perintah CLI tetap ada untuk laptop.

## Langkah 1 — Ambil kode dan jalankan tes

```powershell
git fetch origin
git checkout frontend/yahya
git pull
cd portal
composer install
php artisan migrate        # tidak ada migration baru; harus "Nothing to migrate"
php vendor\bin\phpunit     # harus lulus semua (374 tes, sekitar 3 menit)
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
- [ ] **Cek ekstensi `zip` di server.** `.xlsx` membutuhkan `ZipArchive`. Bersama Syahlan, unggah satu `.xlsx` kecil di menu Impor. Jika muncul pesan "simpan sebagai CSV", catat bahwa server hanya mendukung CSV.

## Langkah 3 — Lengkapi fitur yang belum ada

Kerjakan satu per satu, masing-masing dengan tes di `portal/tests/Feature/AdminSchoolDataTest.php` atau `AdminAccountTest.php`. Yahya membuat tampilannya setelah route dan aturan backend siap.

1. [ ] **Ganti nama kelas** (`PATCH admin/kelas/{id}`). Nama tetap unik tanpa membedakan huruf besar/kecil.
2. [ ] **Hapus kelas kosong** (`DELETE admin/kelas/{id}`). Tolak penghapusan jika kelas masih punya keanggotaan, penugasan, jadwal, atau riwayat absensi. Foreign key memakai `restrict`, jadi tampilkan pesan yang jelas, bukan error 500.
3. [ ] **Edit nama dan NIS siswa.** NIS baru tidak boleh dipakai siswa lain.
4. [ ] **Ubah peran akun** (Operator/Guru) dan **nonaktifkan akun** tanpa menghapus riwayat. Operator tidak boleh mencabut peran operator dari dirinya sendiri atau dari operator terakhir.
5. [ ] **Ekspor data kelas ke Excel**, dengan format yang sama seperti templat impor, supaya data bisa diperbaiki lalu diimpor ulang.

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
