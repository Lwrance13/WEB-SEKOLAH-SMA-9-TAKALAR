# Backend lanjutan: izin operator, penghapusan kelas, ekspor Excel

Acuan: [tugas terbaru](../tugas-terbaru.md) dan [pembagian peran T033](../keputusan-dan-serah-terima.md). Baseline yang diperiksa: `origin/frontend/yahya` pada `a945f69`, 5 Desember 2026. Centang satu langkah setelah bukti untuk langkah itu tersedia. Jangan buat ulang CRUD akun atau data kelas.

## Checklist pengerjaan

- [x] **1. Siapkan dasar kerja dan petakan akses** — Khaidir. Salinan kerja lokal `backend/khaidir-admin` dibuat dari `a945f69`. Branch demo tetap di `473a239`; branch lama Khaidir tidak direset. Pemeriksaan kode: tiga grup rute `publikasi`, `akun`, `kelas` di `portal/routes/web.php` memakai `manage-publications`. `Admin/SessionController.php` juga mensyaratkan izin itu saat login dan selalu mengarahkan operator ke publikasi. Tabel `user_permissions` sudah menerima nama izin bertipe string. Ini pemeriksaan kode, bukan hasil tes aplikasi.
- [x] **2. Pisahkan izin publikasi dari penyiapan** — Khaidir, lokal, 7 Desember 2026. Basis dimajukan ke `b3d03a9`: pengaturan situs Yahya tetap di izin publikasi. Akun, reset sandi, kelas dan impor sekarang mensyaratkan `manage-school-data`. Login dan menu mengikuti peran. Enam suite lulus pada `sman9takalar_test` (**45 tes, 654 asersi**): `AdminLoginTest`, `AdminAccessTest`, `AdminAccountTest`, `AdminSchoolDataTest`, `AdminSiteSettingsTest`, `PublicationWorkflowTest`. Termasuk penolakan baca/tulis dan pencabutan izin pada sesi aktif. [Panduan penunjukan petugas pertama](izin-penyiapan.md) siap untuk Syahlan; belum dijalankan di hosting.
- [x] **3. Amankan hapus kelas** — Khaidir, lokal, 7 Desember 2026. Hapus kelas yang belum dipakai hanya menghapus kelas, keanggotaan siswa dan penugasan guru di kelas itu. Data induk siswa tetap ada walau tanpa NIS atau kelas lain. Konfirmasi operator menjelaskan perbedaan ini. `AdminSchoolDataTest` lulus pada `sman9takalar_test` (**12 tes, 111 asersi**), termasuk penempatan ulang dengan NIS dan ID lama serta penolakan hapus tanpa mengubah jadwal, daftar peserta, atau catatan kehadiran. Belum di-deploy.
- [x] **4. Ekspor data kelas ke `.xlsx`** — Khaidir, lokal, 7 Desember 2026. Di halaman Data kelas dan Impor, operator penyiapan dapat mengunduh daftar siswa, penugasan guru dan mapel aktif hari ini (WITA). Guru atau operator publikasi saja tidak bisa mengunduh. `AdminSchoolDataTest` lulus pada `sman9takalar_test` (**14 tes, 136 asersi**). Berkas unduhan sintetis diunggah kembali dengan tanggal yang sama: NIS `00123` tetap teks, data tidak bertambah atau berubah, termasuk penempatan yang dijadwalkan setelah tanggal ekspor. Belum diuji di hosting.
- [x] **5. Verifikasi backend dan siapkan serah terima** — Khaidir, 7 Desember 2026. Seluruh suite PHPUnit tanpa filter pada MySQL lokal `sman9takalar_test` lulus: **397 tes, 3.532 asersi**, 1 menit 35 detik (PHP 8.3.30; PHPUnit 11.5.58). Branch usulan: `backend/khaidir-admin` → `frontend/yahya`; basis `b3d03a9`. Tidak ada migration baru. Hasil lokal bukan persetujuan merge atau bukti staging.

## Sebelum rilis — menunggu tim

- [ ] **Yahya — integrasi panel.** Periksa menu dan halaman awal: operator publikasi melihat Publikasi/Situs publik, operator penyiapan melihat Data kelas/Akun pengguna, dan guru tanpa izin admin tetap di panel guru.
- [ ] **Arfan — uji pengguna.** Gunakan akun terpisah dan data sintetis. Coba buka langsung menu yang dilarang (`403`); hapus kelas tanpa jadwal dan pastikan siswa tetap ada; coba hapus kelas berjadwal dan pastikan ditolak. Unduh Excel berisi NIS `00123`, lalu impor ulang memakai tanggal pada nama berkas dan periksa tidak ada duplikat.
- [ ] **Syahlan — staging InfinityFree.** Cadangkan aplikasi dan database secara privat. Ikuti [prosedur petugas penyiapan pertama](izin-penyiapan.md) **sebelum** mengaktifkan kode baru, cek `ZipArchive`, lalu uji unduh dan impor `.xlsx` kecil. Catat hasilnya tanpa membagikan data siswa. Belum ada deploy production untuk perubahan ini.

## Cakupan dan bukti

| Kebutuhan | Langkah | Bukti selesai |
|---|---|---|
| Izin publikasi tidak membuka akun/data sekolah | 1, 2, 5 | Login dan rute teruji untuk tiap peran, termasuk penolakan akses |
| Menghapus kelas tidak menghapus identitas siswa | 3, 5 | Tes penghapusan dan perlindungan riwayat |
| Data kelas dapat diekspor dan dibaca lagi oleh pengimpor | 4, 5 | Unduhan berizin dan uji ekspor → impor |