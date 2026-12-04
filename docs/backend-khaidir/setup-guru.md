# Setup guru dan master absensi — T033/T034

> **Pembaruan 4 Des 2026:** di hosting, akun, kelas, siswa, mapel, dan penugasan guru kini dikelola dari panel operator (menu **Akun pengguna** dan **Data kelas**, termasuk impor Excel). Perintah CLI di bawah tetap berlaku untuk laptop. Lihat [tugas terbaru](tugas-terbaru.md).

**Yang disetujui:** setup lewat CLI internal, akun pribadi, penugasan pengguna ke kelas dengan tanggal berlaku, dan daftar mapel aktif yang terpisah dari penugasan. **Yang belum dibuktikan oleh dokumen ini:** penunjukan petugas oleh sekolah, pemasangan migration, pemberian akses kepada orang tertentu, atau keberhasilan login web. Contoh di bawah memakai data sintetis saja.

## Siapa boleh melakukan apa?

| Pihak | Batas akses |
|---|---|
| Tamu | Tidak mendapat roster, absensi, atau rekap siswa. |
| Operator publikasi | Hak publikasi bukan izin absensi dan bukan izin membuka terminal setup. |
| Petugas setup | Sekolah menunjuk petugas dan menentukan akun, kelas, serta masa tugas yang disetujui. Batasi akses OS, terminal aplikasi dan kredensial database ke petugas tersebut. Perintah ini bukan endpoint web dan tidak memeriksa identitas petugas lewat sesi web. |
| Guru/operator berizin absensi | Portal memerlukan `manage-attendance` pada akun pribadi. Penugasan membatasi kelas dan rentang tanggal; tidak ada arti “semua kelas” untuk akun tanpa penugasan. Penambahan penugasan tidak memberi izin portal. Hak baca/tulis pada permintaan web harus ditegakkan oleh integrasi portal. |

## 1. Pastikan sasaran dan buat satu akun

Dari `portal/`, cocokkan lingkungan, nama skema, akun database dan `php artisan migrate:status` dengan rencana pemasangan. Lanjut hanya jika migration `2026_12_02_000003_create_attendance_tables` sudah dipasang oleh penanggung jawab pada skema yang benar. Untuk latihan gunakan skema lokal terisolasi, bukan database sekolah. Jangan membagikan konfigurasi privat atau memberi akses MySQL global.

Jalankan `php artisan attendance:account` di terminal interaktif. Untuk latihan gunakan misalnya `guru-uji@example.test` dan nama `Guru Uji`. Ketik sandi baru langsung pada dua prompt tersembunyi (minimal 12 karakter, maksimal 72 byte). Jangan memakai argumen, CSV, riwayat shell, atau chat untuk sandi. Catat **ID yang dicetak**. Akun baru bukan operator publikasi dan belum punya izin absensi. Jika email sudah ada, perintah berhenti tanpa mengubah apapun. Verifikasi pemilik dan ID akun lama dengan petugas sebelum melanjutkan; jangan membuat akun bersama atau mereset sandi lewat impor.

## 2. Periksa dan terapkan master serta masa tugas

Simpan CSV UTF-8 privat **di luar repo dan `public/`**. Tanpa header, maksimal 500 baris data dan 256 KiB. Satu baris per entri; nama dengan koma harus diapit tanda petik ganda. Gunakan kode internal stabil, bukan nama sebagai kunci: 1–32 karakter, mulai huruf `A–Z`, lalu huruf besar, angka, `_` atau `-`. Kode unik per jenis master. Jangan isi NISN, NIK, kontak, alasan medis atau data siswa nyata pada latihan.

Contoh sintetis: **ganti `ID_AKUN_UJI` dengan ID numerik yang telah diverifikasi**, bukan nomor tebakan.

```csv
class,KLS-A,Kelas Uji A
class,KLS-B,Kelas Uji B
subject,MAP-1,Mapel Uji,1
student,SIS-A,Siswa Uji A
membership,SIS-A,KLS-A,2027-01-04,2027-03-31
membership,SIS-A,KLS-B,2027-04-01,2027-06-30
assignment,ID_AKUN_UJI,KLS-A,2027-01-04,2027-06-30
```

- `subject,kode,nama,1|0`: `1` aktif, `0` tidak aktif. Mapel tidak melekat pada satu guru atau kelas.
- `membership,kode_siswa,kode_kelas,mulai,akhir` dan `assignment,id_pengguna,kode_kelas,mulai,akhir`: tanggal kalender `YYYY-MM-DD`, kedua batas **inklusif**. Akhir kosong (pertahankan koma terakhir) berarti belum ada tanggal akhir; pilih tanggal akhir terbatas bila mandat memiliki batas. Satu siswa tidak boleh berada di dua kelas pada tanggal yang sama. Satu pengguna boleh bertugas di beberapa kelas; dua periode untuk pasangan pengguna–kelas yang sama tidak boleh bertumpuk.
- Rujukan master boleh berasal dari berkas yang sama atau batch sebelumnya. Impor hanya menambah baris baru dan mengenali baris identik; tidak mengganti nama, status aktif atau akhir periode lama. Untuk perpindahan, mulai kelas baru setelah akhir kelas lama. Jika periode lama masih terbuka atau master perlu diubah, **berhenti** dan minta koreksi terpisah yang disetujui; jangan menghapus riwayat atau membuat kode kedua untuk identitas yang sama. Baris fixture tanpa `setup_key` tidak dicocokkan berdasarkan nama.

1. Periksa: `php artisan attendance:setup "C:\latihan-privat\guru.csv" --dry-run`. Tidak menulis ke tabel. Cocokkan jumlah **baru/identik**, kode master, ID akun dan periode dengan mandat. Duplikat di dalam berkas ditolak walaupun identik. Kesalahan menunjukkan baris pertama yang perlu diperbaiki.
2. Bila ringkasan benar dan file tidak berubah, jalankan `php artisan attendance:setup "C:\latihan-privat\guru.csv" --apply`. Proses memeriksa ulang seluruh batch dalam satu transaksi. Referensi hilang, konflik isi, atau periode bertumpuk menggagalkan seluruh impor. Bandingkan SHA-256 dan jumlah dengan hasil pemeriksaan; SHA mengidentifikasi berkas, bukan bukti persetujuan. Tanpa salah satu mode, atau jika keduanya dipilih, perintah menolak berjalan.
3. Ulangi `--dry-run`: hasil yang diharapkan **baru 0**, seluruh baris identik. `--apply` pada berkas yang sama tidak menggandakan riwayat. Setup tidak membentuk pertemuan, mengisi kehadiran, memberi izin, atau mengirim pesan.

## 3. Beri atau cabut izin web secara terpisah

Hanya atas mandat untuk **satu orang**: jalankan `php artisan attendance:permission grant ID_AKUN_UJI` (ganti placeholder) dan ketik email akun yang disetujui saat diminta. ID dan email harus cocok. Perintah hanya memberi `manage-attendance`; tidak memberi kelas atau izin publikasi. Untuk menutup akses absensi, gunakan `php artisan attendance:permission revoke ID_AKUN_UJI` dan verifikasi email dengan cara yang sama. Pencabutan tidak menghapus riwayat penugasan, roster, atau audit. Catat petugas, waktu, referensi persetujuan, ID internal dan hasil aktual di catatan operasional terbatas; jangan simpan sandi atau CSV di sana.

## Catatan untuk integrasi

`classes`, `subjects`, dan `students` memiliki `setup_key` unik **nullable**; fixture dan integrasi lain tetap bisa menyisipkan `name` tanpa kode. `schedules.start_date/end_date` selalu diisi (untuk `once`, keduanya sama dengan `date`). Satu jadwal menghasilkan paling banyak satu pertemuan per tanggal. Roster historis mengikat pertemuan dengan siswa; relasi majemuk mencegah penyimpanan absensi untuk siswa di luar roster dan mengikat audit ke catatan asal. Audit memakai `created_at` saja. Seluruh FK menolak penghapusan induk yang masih dirujuk. Pembentukan roster, pemeriksaan bentrok jadwal, dan otorisasi web bukan pekerjaan CLI setup. Tabel kontak wali, persetujuan kanal, dan pengiriman belum dibuat; semuanya menunggu T045.