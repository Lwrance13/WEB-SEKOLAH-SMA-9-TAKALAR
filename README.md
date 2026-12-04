# Website SMA Negeri 9 Takalar

Repositori kerja tim. **Frontend publik dan panel admin sudah berupa Laravel Blade**, bukan hanya gambar Figma. Backend dan database belum diimplementasikan; pratinjau lokal memakai fixture baca-saja.

| Anggota | Tanggung jawab |
| --- | --- |
| Muh Arfan Maulana | UI/UX hanya dashboard/panel admin dan guru, HP/laptop; bukan halaman publik |
| Muh Yahya | Seluruh frontend: publik dan panel admin |
| Khaidir | Backend, autentikasi, validasi server, migration, MySQL |
| Nur Syahlan Ruslan | Deployment setelah integrasi — uji coba di InfinityFree: [docs/deploy-syahlan/infinityfree.md](docs/deploy-syahlan/infinityfree.md) |

## Mulai di laptop anggota

Prasyarat: Git, PHP 8.2 yang kompatibel dengan `portal/composer.lock`, Composer, serta ekstensi yang diminta Composer.

```powershell
git clone --branch frontend/yahya https://github.com/Lwrance13/WEB-SEKOLAH-SMA-9-TAKALAR.git
Set-Location WEB-SEKOLAH-SMA-9-TAKALAR\portal
composer install
php -S 127.0.0.1:8793 -t public tools\preview.php
```

- Situs publik: http://127.0.0.1:8793/
- Panel admin: http://127.0.0.1:8793/admin/login
- Portal guru/absensi: http://127.0.0.1:8793/guru/login — pilih **Buka demo guru** pada bilah kuning.
- Keluar dari server pratinjau: `Ctrl+C`.

**Tidak perlu akun atau MySQL untuk melihat pratinjau.** Gunakan tautan di bilah kuning panel untuk berpindah layar. Tombol login/simpan/terbit/tarik/hapus/logout merespons HTTP 501 karena backend belum tersambung; tidak ada penyimpanan palsu. Jangan deploy server pratinjau.

Perluasan absensi menampilkan jadwal per mata pelajaran, kelas/siswa fiktif, Hadir/Izin/Sakit/Alpa, koreksi, rekap harian/bulanan dan pratinjau pesan wali. Ekspor resmi serta pengiriman notifikasi belum aktif (HTTP 501). Jangan memasukkan data siswa asli. Modul ini milik frontend Yahya; backend dan hak akses menjadi pekerjaan Khaidir. Panduan PDF memuat langkah UI/UX Arfan di halaman 4 dan checklist layar admin/guru di halaman 9–10. Kontrak perluasan ada di [PRD bagian 9](PRD.md#9-perluasan-portal-guru-dan-absensi-siswa) dan [README portal](portal/README.md#kontrak-portal-guru-dan-absensi).

## Melanjutkan pekerjaan Khaidir

1. Ambil branch `frontend/yahya`, lalu buat branch kerja sendiri:

   ```powershell
   git switch -c backend/khaidir
   ```

2. Baca [PRD](PRD.md) dan [kontrak integrasi frontend](portal/README.md).
3. Lengkapi kerangka Laravel di `portal` tanpa menimpa Blade, aset, atau manifest dependensi yang sudah ada. Folder ini belum memiliki `artisan`, controller, model, migration, atau entry point produksi.
4. Implementasikan route bernama dan variabel view sesuai kontrak; ganti adapter fixture dengan kueri MySQL. Jangan memakai `tools/preview.php` sebagai aplikasi produksi.
5. Prioritaskan demo Pengumuman: draf di database, terbit, edit, tarik, hapus. Akses langsung detail draf harus HTTP 404.
6. Jalankan pengujian backend dan uji bersama tim, lalu push branch sendiri dan buat pull request. Jangan force-push atau menimpa branch rekan.

## Isi repositori

- [portal](portal/): Blade publik/admin, CSS/JS, aset web, alat pratinjau, dan uji antarmuka.
- [Panduan kerja tim PDF](Panduan-Kerja-Tim-SMAN-9-Takalar.pdf) dan [sumber HTML](Panduan-Kerja-Tim-SMAN-9-Takalar.html).
- [PRD](PRD.md): lingkup serta kriteria demo.

Foto versi web berasal dari aset yang dikirim tim. Konfirmasi izin sekolah sebelum penerbitan resmi. Foto mentah, ZIP ekspor, prototipe desain lama, `vendor`, `.env`, token, dan konfigurasi editor tidak dilacak Git.
