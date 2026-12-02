# Pemeriksaan Beranda dan integrasi Blade–Laravel (T027–T028)

**2 Desember 2026 · `backend/khaidir` · basis `8228ffd` dengan perubahan lokal.** T027 selesai untuk aplikasi lokal. Uji teknis T028 lulus; uji bersama Yahya belum tercatat. Tidak ada perubahan pada Blade, aset, skema, maupun data sekolah.

## Aplikasi nyata: Artisan, Chrome, dan MySQL tes

| Pemeriksaan | Hasil yang diamati |
|---|---|
| Navigasi publik | Pada viewport laptop 1440 px dan HP 390 px, tautan Beranda → Profil → Kontak → Penerimaan → Beranda membuka halaman yang benar. Menu HP berubah dari **Buka menu** ke **Tutup menu** saat dibuka. Setelah halaman dan font selesai dimuat, tidak ada luapan horizontal pada keempat halaman. Ini emulasi viewport, bukan uji perangkat fisik. |
| Beranda kosong, satu, melebihi batas | Tanpa publikasi, ketiga bagian menampilkan pesan kosong. Dengan satu publikasi terbit per jenis, setiap bagian menampilkan satu. Dengan 16 Pengumuman, 4 Berita, 4 Agenda terbit, dan 1 Pengumuman draf, masing-masing ringkasan menampilkan 3; grid **Berita terbaru** hanya dua teratas sesuai urutan. |
| Informasi statis | Profil membaca visi dan delapan misi dari konfigurasi; kepala sekolah yang belum dikonfirmasi tetap ditandai. Kontak tidak menampilkan tautan peta dan Penerimaan tidak menampilkan tombol pendaftaran aktif selama URL resmi kosong. Empat tahap jadwal penerimaan tetap menunggu jadwal resmi. Data uji pada `StaticSchoolPagesTest` hanya mengganti konfigurasi dalam proses tes. |
| Filter dan halaman kedua tanpa JavaScript | Operator memilih Pengumuman + Terbit: 16 hasil, 15 pada halaman pertama. **Berikutnya** mempertahankan `type=announcement`, `status=published`, dan `page=2`. Tautan edit pada satu-satunya baris halaman kedua membuka ID yang tepat. |
| Validasi server tanpa JavaScript | Dari form tambah bawaan, operator mengganti jenis ke Agenda dan mengirim tanpa tanggal. POST kembali ke form dengan pesan tanggal wajib. Jenis, judul, isi, dan lokasi tetap terisi; seluruh 25 baris MySQL tetap identik. |
| Edit dan baca ulang tanpa JavaScript | Operator mengubah judul dan isi Pengumuman terbit dari halaman kedua. Pengunjung di sesi terpisah memuat ulang **URL yang sudah dibuka sebelum edit** dan membaca judul baru serta `Layanan pukul 10.00 WITA.`. ID, slug, waktu terbit, jumlah baris, dan seluruh publikasi lain tetap. |

Tes HTTP terarah `StaticSchoolPagesTest` dan `HomePageTest`: **6 tes, 81 asersi**, lulus. Setelah fixture browser dibersihkan, database tes kembali berisi **0 pengguna dan 0 publikasi**. Suite penuh dan geladi restart T024 tidak diulang.

**Batas informasi resmi:** `config/site.php` mengacu pada foto papan sekolah yang diserahkan tim untuk visi/misi. Peta, URL pendaftaran, alamat lengkap, kontak, jadwal PPDB, dan angka statistik yang belum disetujui tidak diisi. Foto yang sudah ada berasal dari paket aset tim; tidak ada foto baru. README menyebut galeri disetujui, tetapi bukti izin per foto tidak ditemukan di repo. Sebelum publikasi di luar lingkungan lokal, cocokkan berkas foto dengan izin sekolah; jangan memakai hasil tes ini sebagai bukti izin.

## Pratinjau asli: tanpa MySQL

Empat skrip berikut dijalankan **tanpa modifikasi** pada PHP dengan router `tools/preview.php`, terpisah dari Artisan. Respons **501** pada operasi tulis memang diharapkan di sini; itu **bukan** bukti bahwa backend menyimpan data.

| Skrip di `portal/tests/` | Hasil | Cakupan |
|---|---|---|
| `admin_ui.py` | Lulus (exit 0) | Form, filter, pagination, konfirmasi hapus; termasuk tanpa JavaScript. |
| `public_ui.py` | Lulus (exit 0) | Navigasi, halaman publik, detail, 404, dan Sorotan. |
| `teacher_ui.py` | Lulus (exit 0) | Form absensi, koreksi, rekap, notifikasi dan batas 501; **bukan** backend guru. |
| `parallax_ui.py` | Lulus (exit 0) | 24 halaman, stabilitas kontrol, reduced motion, cetak dan transisi. |

## Yang perlu dilakukan bersama Yahya

1. Gunakan **Artisan dan database lokal khusus latihan** dengan data fiktif, bukan server preview. Ulangi tiga baris terakhir tabel aplikasi nyata: filter ke halaman kedua, Agenda tanpa tanggal, lalu edit publikasi dan muat ulang URL yang sama sebagai tamu. Coba alur tanpa JavaScript.
2. Cocokkan hasil dengan tampilan yang Yahya serahkan. Jika berbeda, catat halaman, langkah, lebar layar dan hasil aktual; jangan lampirkan sandi, cookie, atau data pribadi.
3. Catat tanggal, peserta, versi yang diuji, serta hasil atau temuan di sini. **Status sekarang: belum diuji bersama Yahya.** Centang T028 hanya sesudah verifikasi bersama selesai.