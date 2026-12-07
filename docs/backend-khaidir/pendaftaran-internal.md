# Mencoba pendaftaran siswa di laptop

Simulasi lokal di branch `fitur/pendaftaran-siswa`. Gunakan data fiktif. Formulir tidak meminta NIK, NISN, atau dokumen. Ini bukan jalur penerimaan resmi dan tidak mengirim email.

1. **Calon siswa:** buka `/penerimaan` → **Isi formulir pendaftaran**, isi nama, asal sekolah dan satu email kontak. Setelah mengirim, salin kode pribadi yang ditampilkan sekali. Kode tidak dikirim ke email dan tidak dapat dilihat petugas.
2. **Petugas:** masuk di `/admin/login` memakai akun lokal dengan `manage-school-data`, lalu buka **Pendaftaran siswa**. Pilih nama dan catat satu keputusan (*Diterima* atau *Tidak diterima*). Penyimpanan kedua tidak menimpa keputusan pertama. Status ini tidak menambahkan siswa ke kelas secara otomatis. Akun guru dan operator publikasi saja tidak memiliki akses.
3. **Cek hasil:** dari browser lain, buka `/penerimaan/status`, lalu tempel kode. Hanya status yang ditampilkan, bukan nama, email, atau daftar peserta. Jangan membagikan kode. Jika kode hilang, simulasi ini belum menyediakan pemulihan mandiri.

**Teknis:** tabel terpisah `school_applications`, migration `2026_12_07_000001_create_school_applications_table.php`. Database menyimpan hash kode dan email terenkripsi, serta petugas dan waktu keputusan. Gunakan APP_KEY lokal yang sama untuk membaca email kembali. Tidak ada perubahan schema pada tabel siswa atau pengguna. Tes ada di `InternalAdmissionsTest`.

**Batas rilis:** `config/admissions.php` mengaktifkan alur internal hanya untuk `APP_ENV=local`; renderer preview tetap menggunakan halaman informasi lama. Jangan mengubah hosting menjadi `local`. Sebelum dipakai dengan data sungguhan, sekolah perlu menetapkan jadwal, persyaratan, kewenangan petugas, pemberitahuan privasi, retensi/penghapusan, pemulihan kode dan prosedur koreksi keputusan. Uji migration, cadangan, dan pemulihan kunci di staging terlebih dahulu.