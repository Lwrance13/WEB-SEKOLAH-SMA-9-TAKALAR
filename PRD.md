# PRD Website SMA Negeri 9 Takalar

Status: Draf implementasi MVP  
Pengguna dokumen: Tim pengembang dan GitHub Copilot

## 1. Tujuan

Bangun website sekolah yang bisa dipakai siswa, orang tua, calon siswa, dan masyarakat untuk mencari informasi SMA Negeri 9 Takalar. Operator sekolah dapat memperbarui berita, pengumuman, dan agenda lewat panel admin. Ketiga jenis konten tersebut disimpan di database dan dibaca dari database oleh halaman publik.

Demo utama untuk dosen pembimbing adalah alur dari panel admin sampai halaman publik. Setelah operator menerbitkan, mengedit, atau menghapus pengumuman, pengunjung melihat hasilnya tanpa tim pengembang mengubah kode.

## 2. Pengguna dan hak akses

| Pengguna | Hak akses |
| --- | --- |
| Pengunjung | Buka halaman publik tanpa akun. Lihat berita, pengumuman, dan agenda yang sudah terbit. |
| Operator atau admin | Login dan logout. Lihat semua konten, termasuk draf. Tambah, lihat, edit, terbitkan, tarik dari publikasi, dan hapus konten. |

Satu peran admin cukup untuk MVP. Akun awal disiapkan lewat proses setup oleh tim. Registrasi akun publik berada di luar lingkup.

## 3. Lingkup MVP

### Halaman publik

| Halaman | Isi dan perilaku |
| --- | --- |
| Beranda | Identitas singkat sekolah, navigasi, berita dan pengumuman terbaru yang sudah terbit, serta agenda terdekat yang sudah terbit. |
| Profil | Sejarah singkat, visi dan misi, serta informasi kepala sekolah yang sudah dikonfirmasi. |
| Berita | Daftar berita terbit dan halaman detail. Urutkan dari waktu terbit terbaru. |
| Pengumuman | Daftar pengumuman terbit dan halaman detail. Urutkan dari waktu terbit terbaru. |
| Agenda | Daftar agenda mendatang yang terbit, urut dari tanggal kegiatan paling dekat. Detail menampilkan tanggal dan lokasi jika tersedia. |
| Penerimaan Siswa Baru | Informasi jadwal, syarat, alur, dan tautan pendaftaran resmi jika tersedia. |
| Kontak | Alamat dan kontak resmi sekolah serta tautan peta jika sudah dikonfirmasi. |

Untuk MVP, teks Profil, Kontak, dan Penerimaan Siswa Baru bisa disimpan sebagai konten statis. Beranda dan halaman Berita, Pengumuman, serta Agenda wajib mengambil konten publikasinya dari database. Jika daftar kosong, tampilkan pesan singkat sesuai konteks, misalnya “Belum ada pengumuman.”

### Panel admin

- Halaman login dan tombol logout.
- Daftar konten dengan filter jenis dan status.
- Form tambah dan edit. Judul, jenis, dan isi wajib diisi. Tanggal kegiatan wajib untuk agenda.
- Konten baru bisa disimpan sebagai draf atau langsung diterbitkan.
- Admin bisa menarik konten dari publikasi dengan mengembalikan statusnya ke draf.
- Penghapusan meminta konfirmasi dan menghilangkan konten dari daftar serta halaman detail publik.
- Tampilkan pesan sukses atau pesan validasi yang jelas. Pertahankan isian form saat ada kesalahan validasi.

### Tahap berikutnya

Direktori guru, galeri, prestasi, pencarian, unggah media lewat admin, dan manajemen pengguna bisa ditambahkan setelah MVP. Formulir pendaftaran siswa, portal siswa, nilai, pembayaran, dan e-learning berada di luar lingkup versi pertama. Portal guru dan absensi siswa adalah perluasan terpisah pada bagian 9; target demo Pengumuman tetap berlaku.

## 4. Spesifikasi database

Gunakan database relasional yang persisten dan buat skemanya lewat migration. Gunakan satu tabel publikasi karena berita, pengumuman, dan agenda memakai alur pengelolaan yang sama.

| Tabel | Kolom minimum |
| --- | --- |
| `users` | `id`, `name`, `email` (unik), `password` (hash), `created_at`, `updated_at`. |
| `publications` | `id`, `author_id` (relasi ke `users.id`), `type` (`news`, `announcement`, `event`), `title`, `slug`, `body`, `status` (`draft`, `published`), `published_at`, `event_date`, `location`, `created_at`, `updated_at`. |

- Buat `slug` dari judul, pastikan unik per jenis, dan pertahankan saat judul diedit supaya tautan tetap berfungsi.
- Isi `published_at` saat konten diterbitkan dan kosongkan saat dikembalikan ke draf. Edit pada konten yang sedang terbit langsung terlihat di publik setelah disimpan dan mempertahankan waktu terbitnya.
- `event_date` wajib untuk jenis `event`. `location` opsional. Pakai zona waktu Makassar saat menentukan hari ini untuk agenda.
- Halaman publik hanya membaca konten dengan status `published`. Akses langsung ke URL draf atau konten yang dihapus mengembalikan halaman 404.
- Siapkan data contoh yang jelas bertanda demo. Data sekolah yang masih diproses bisa diganti setelah diterima dan dikonfirmasi. Gunakan data contoh hanya di lingkungan pengembangan atau demo.

## 5. Teknis dan keamanan

- Usulan stack jika tim belum memilih: Laravel + Blade untuk web dan panel admin, serta MySQL untuk database. Ini usulan implementasi. Tim bisa memilih stack lain dengan memenuhi alur dan kriteria penerimaan yang sama.
- Gunakan autentikasi bawaan framework dan lindungi semua operasi admin di server. Form login saja tidak cukup.
- Validasi input di server, aktifkan proteksi CSRF untuk form yang mengubah data, dan tampilkan teks dari database dengan escaping bawaan.
- Simpan pengaturan koneksi dan kredensial di environment lokal. Sertakan contoh konfigurasi tanpa rahasia dan langkah setup di README saat implementasi dimulai.
- Gunakan Bahasa Indonesia di antarmuka. Pastikan navigasi dan form bisa dipakai di HP maupun laptop. Beri label pada form dan teks alternatif pada foto yang membawa informasi.
- Publikasikan kontak dan foto yang sudah disetujui sekolah. Website MVP tidak membutuhkan NISN, NIK, nilai, atau dokumen pribadi siswa.

## 6. Pembagian tugas tim

| Orang | Tugas | Hasil tahap pertama |
| --- | --- | --- |
| Muh Arfan Maulana | Desain UI/UX admin dan guru saja | Rancangan dashboard/panel admin dan portal guru untuk HP/laptop, termasuk login, publikasi, jadwal, absensi, rekap dan pratinjau notifikasi sesuai fitur frontend yang ada. Tidak mendesain halaman publik atau mengerjakan kode/backend. |
| Muh Yahya | Seluruh frontend (publik dan admin) | Navigasi, semua halaman publik, daftar/detail publikasi, login, daftar konten, form tambah/edit, dan konfirmasi hapus dalam Blade. |
| Khaidir | Backend dan database | Migration, penyiapan akun admin, login dan hak akses, validasi server, penyimpanan konten, serta pengambilan data publik. |
| Nur Syahlan Ruslan | Deployment | Server demo, konfigurasi lingkungan, pemasangan versi teruji, dan prosedur pemulihan setelah integrasi. |

Alur kerja tim memakai satu repositori GitHub. Setiap anggota mengerjakan branch masing-masing dan menggabungkannya melalui pull request. Pengujian demo dilakukan bersama sesuai tanggung jawab masing-masing; pratinjau frontend bukan pengganti database atau autentikasi server.

## 7. Kriteria penerimaan

- [ ] Pengunjung bisa membuka Beranda dan daftar Pengumuman tanpa login.
- [ ] Pengunjung tidak bisa membuka panel admin atau mengirim permintaan perubahan konten tanpa autentikasi.
- [ ] Admin bisa login dan menyimpan pengumuman sebagai draf. Draf terlihat di admin dan URL detailnya mengembalikan 404 di situs publik.
- [ ] Setelah diterbitkan, pengumuman muncul di daftar publik dan detailnya bisa dibuka. Data tetap ada setelah server aplikasi dimulai ulang.
- [ ] Saat pengumuman terbit diedit, perubahan terlihat di halaman publik. Mengembalikannya ke draf atau menghapusnya membuat konten hilang dari daftar publik dan URL detail mengembalikan 404.
- [ ] Berita dan agenda mengikuti alur publikasi yang sama. Form agenda menolak data tanpa tanggal kegiatan.
- [ ] Beranda menampilkan publikasi terbaru dan agenda mendatang dari database. Daftar kosong punya pesan yang jelas.
- [ ] Navigasi publik serta form admin bisa dipakai pada layar HP dan laptop.
- [ ] Panduan setup lokal menjelaskan cara mengatur database, menjalankan migration, menyiapkan akun admin, dan menjalankan aplikasi.

## 8. Urutan kerja untuk Copilot

1. Baca PRD dan cek isi proyek. Kalau sudah ada stack atau struktur yang dipilih tim, lanjutkan dari situ.
2. Siapkan konfigurasi lokal, migration, dan autentikasi admin. Tambahkan data contoh untuk pengembangan.
3. Selesaikan alur **Pengumuman** dari form admin, penyimpanan database, hingga daftar dan detail publik. Uji alurnya sesuai kriteria penerimaan.
4. Pakai pola yang sama untuk Berita dan Agenda. Sambungkan ringkasan publikasi ke Beranda.
5. Lengkapi halaman Profil, Kontak, dan Penerimaan Siswa Baru. Tandai informasi yang masih menunggu data sekolah.

## 9. Perluasan: portal guru dan absensi siswa

Disepakati sebagai **frontend demo dahulu oleh Muh Yahya**. Khaidir mengerjakan backend, autentikasi dan MySQL berikutnya; Arfan meninjau UI/UX dan Syahlan melakukan deploy setelah integrasi teruji. Perluasan ini tidak menjadikan pratinjau frontend sebagai aplikasi absensi produksi.

- Setiap guru memakai akun sendiri yang disiapkan operator, tanpa registrasi publik.
- Guru/operator mencatat siswa secara manual **per pertemuan mata pelajaran/jam mengajar**, bukan satu status per hari.
- Guru dapat menambah jadwal sendiri untuk kelas yang sudah ditugaskan: memilih mapel dari daftar operator, jam mulai/selesai WITA dan label jam pelajaran. Pilihan jadwal sekali (tanggal tertentu) atau mingguan (hari, tanggal mulai dan akhir). Setelah valid tersimpan di backend, jadwal langsung aktif tanpa persetujuan operator. Guru tidak membuat master mapel/penugasan baru. Backend wajib menolak bentrok waktu guru/kelas dan rentang mingguan yang tidak memiliki hari terpilih.
- Tampilkan jadwal, kelas yang diampu, dan daftar siswa. Status: Hadir, Izin, Sakit, Alpa; kosong tetap **belum dicatat**, tidak otomatis alpa.
- Setiap siswa wajib memiliki satu status sebelum penyimpanan satu pertemuan. Catatan opsional, alasan wajib untuk koreksi catatan yang sudah tersimpan. Perubahan diaudit.
- Rekap harian dan bulanan memakai zona `Asia/Makassar`; hitungan adalah siswa-pertemuan, bukan hari. Kelas/jadwal belum tercatat dan pertemuan mendatang tidak dianggap alpa.
- Sediakan tindakan ekspor Excel/PDF serta pratinjau cetak. File resmi harus dihasilkan dari kueri berizin, bukan data sembarang dari browser.
- Sediakan pratinjau dan konfirmasi notifikasi orang tua. Kanal pengiriman, persetujuan wali, retensi data, aturan koreksi dan waktu pengiriman harus disepakati sekolah sebelum layanan diaktifkan. Jangan otomatis mengirim saat absensi disimpan.
- Data contoh wajib fiktif, tanpa nama/kontak siswa atau wali asli. Data absensi, rekap, riwayat, dan ekspor tidak boleh tersedia di situs publik.
- Pada produksi, guru hanya dapat membaca/mengubah pertemuan yang menjadi penugasannya; operator memerlukan izin absensi tersendiri. Akun guru tidak boleh mendapat hak pengelolaan publikasi hanya karena sudah login.

**Batas demo frontend:** form login, simpan/koreksi, logout, dan kirim pesan mengembalikan HTTP 501. Tombol ekspor resmi juga memberi 501, bukan file palsu. Perubahan isian tidak dipersistenkan. Alat preview tidak boleh dideploy atau dipakai memasukkan data nyata.

**Uji integrasi Khaidir:** hak akses lintas guru/kelas dan tamu ditolak; absensi unik per siswa/pertemuan; simpan atomik; koreksi memiliki alasan dan jejak perubahan; konflik dua penyunting tidak menimpa data diam-diam; rekap cocok dengan database dan tetap setelah restart; ekspor mengikuti filter/izin; notifikasi hanya ke wali terverifikasi, tidak ganda, status gagal/terkirim berasal dari layanan nyata. Kontrak frontend tersedia di `portal/README.md`.