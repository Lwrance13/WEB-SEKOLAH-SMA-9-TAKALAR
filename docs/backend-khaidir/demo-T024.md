# T024 — Satu pengumuman, dua jendela

**Geladi backend lokal lulus pada 2 Desember 2026.** Setelah Laravel dihentikan dan dijalankan kembali, pengunjung masih dapat membaca pengumuman **ID `1560`** pada URL yang sama. Seluruh kolom baris MySQL, termasuk isi dan waktu terbit, sama persis sebelum dan sesudah restart.

- **Objek uji:** `[DEMO] Jadwal layanan perpustakaan`, jenis `announcement`.
- **URL selama geladi:** `http://127.0.0.1:8824/pengumuman/demo-jadwal-layanan-perpustakaan`. Ini alamat lokal, bukan situs demo yang tetap tersedia.
- **Lingkungan:** aplikasi Laravel melalui Artisan, MySQL `sman9takalar_test`, branch lokal `backend/khaidir` berbasis `8228ffd` dengan perubahan lokal. Dua sesi Chrome terisolasi: A sebagai operator sementara, B tidak pernah login. Semua perubahan publikasi dilakukan melalui tombol di A; koneksi MySQL terpisah membaca hasilnya.

| Pemeriksaan (WITA) | Jendela A — operator | Jendela B — pengunjung | Hasil di MySQL |
|---|---|---|---|
| Akses awal · 18:17:32 | Login berhasil; daftar admin kosong. | Beranda dan daftar 200. Membuka panel dan mencoba menyimpan dari sesi tamu diarahkan ke login (302). | 0 publikasi, termasuk setelah permintaan tamu. |
| Simpan draf · 18:17:34–35 | Form tambah menyimpan `Layanan dimulai pukul 09.00 WITA.`; daftar menampilkan **Draf**. | Tidak ada di Beranda/daftar; [detail 404](bukti-T024/01-draf.png). | 1 baris, ID `1560`, status `draft`, `published_at = NULL`. |
| Terbitkan · 18:17:38 | Status **Terbit**; tautan publik menunjuk ke URL di atas. | Judul muncul di Beranda dan daftar; [detail 200, isi 09.00](bukti-T024/02-sebelum-restart.png). | ID dan slug tetap; `published_at = 18:17:36`. |
| Restart aplikasi saja · 18:17:38–41 | Setelah proses baru siap, URL edit yang sama tetap dapat dibuka dan menunjukkan `09.00 WITA`. | Pada URL yang sama, [detail tetap 200 dan berisi 09.00](bukti-T024/03-sesudah-restart.png). | Saat aplikasi mati dan setelah aktif lagi: **seluruh kolom identik** dengan baris sebelum restart. |
| Edit saat terbit · 18:17:43 | **Simpan perubahan** mengubah isi menjadi `Layanan dimulai pukul 10.00 WITA.` tanpa menerbitkan ulang. | [Detail 200 menampilkan 10.00](bukti-T024/04-sesudah-edit.png) pada URL yang sama. | ID, slug, dan `published_at = 18:17:36` tetap. |
| Tarik ke draf · 18:17:45 | Panel menampilkan **Draf**. | Hilang dari Beranda/daftar; detail kembali 404. | ID `1560` tetap ada, isi 10.00; `published_at = NULL`. |
| Terbitkan lagi, lalu Batal hapus · 18:17:47–48 | Terbitkan kembali, buka dialog **Hapus konten**, lalu pilih **Batal**. | Beranda, daftar, dan URL detail tetap menampilkan pengumuman; detail 200 berisi 10.00. | ID `1560`, waktu terbit baru `18:17:45`; seluruh kolom tetap setelah Batal. |
| Konfirmasi hapus · 18:17:50 | **Hapus** mengembalikan operator ke daftar berisi 0 konten. | Tidak ada di Beranda/daftar; [URL lama 404](bukti-T024/05-setelah-hapus.png). | 0 publikasi. |
| Keluar · 18:17:52 | Setelah **Keluar**, membuka kembali panel diarahkan ke login (302). | Sesi B juga tetap diminta login jika membuka panel. | 0 publikasi; akun sementara dibersihkan setelah verifikasi. |

**Bukti restart:** port `8824` menolak koneksi di antara dua proses. PID Artisan berubah dari `12624` ke `9620`, dan PID pelayan HTTP dari `6336` ke `14824`. MySQL tetap pada PID `11608`; koneksi pengamat yang sama dapat membaca baris bahkan saat HTTP berhenti. Tidak ada migration, seeding, impor, atau reset database selama geladi.

**Untuk mengulang di depan dosen:** ikuti tabel dari atas pada aplikasi dan database lokal khusus demo. Catat ID, slug, dan waktu dari percobaan baru. Pada langkah restart, hentikan **hanya Artisan**, lalu jalankan lagi pada host dan port yang sama dengan konfigurasi, kunci aplikasi, dan database yang sama. Setelah konfirmasi hapus, URL memang diharapkan 404; simpan bukti sebelum menghapus.

**Batas bukti:** geladi ini memakai Chrome otomatis dan HTTP loopback, bukan presentasi langsung atau uji HTTPS dari perangkat lain. Verifikasi staging bersama Syahlan tetap T032. Setelah geladi, regresi backend lulus **88 tes, 1.252 asersi**; database tes kembali berisi **0 pengguna dan 0 publikasi**.