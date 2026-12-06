# Menunjuk operator penyiapan pertama

Sekolah menentukan petugasnya; Khaidir menyiapkan aplikasi dan Syahlan menangani pemasangan di hosting. Izin ini sensitif: petugas dapat membuat akun, mengubah peran, dan mereset sandi orang lain. Jangan membagikannya kepada semua operator atau akun demo.

| Izin tersendiri | Akses |
|---|---|
| Publikasi (`users.is_operator`) | Publikasi dan pengaturan situs publik. |
| Penyiapan (`user_permissions`: `manage-school-data`) | Akun/sandi, data kelas, mapel, penugasan, impor dan unduhan Excel daftar kelas aktif. Unduhan memuat nama dan NIS siswa; simpan secara privat. Izin ini tidak membuka rekap absensi guru. Halaman awalnya Data kelas jika tidak memiliki izin publikasi. |
| Guru (`user_permissions`: `manage-attendance`) | Portal guru sesuai penugasan; tidak memberikan akses ke panel admin. |

## Sebelum memasang pembaruan

1. Pastikan petugas punya **akun pribadi yang sudah ada**. Cocokkan ID dan email dengan petugas, periksa nama database, dan buat cadangan privat sesuai prosedur deploy. Jangan ekspor atau membagikan kolom sandi. Tidak ada migration, perubahan `is_operator` atau pemberian izin otomatis.
2. Dalam jendela pemeliharaan, gunakan phpMyAdmin pada **database yang dituju**. Langkah ini juga bisa dipakai pada database lokal. Jalankan pernyataan berikut dalam satu kiriman, setelah mengganti **kedua** nilai contoh. Nilai contoh sengaja tidak menunjuk akun mana pun.

   ```sql
   SET @petugas = 0, @email = 'ganti-dengan-email-petugas@example.invalid';
   INSERT INTO user_permissions (user_id, permission, created_at, updated_at)
   SELECT u.id, 'manage-school-data', NOW(), NOW()
   FROM users AS u
   WHERE u.id = @petugas AND u.email = @email
     AND NOT EXISTS (SELECT 1 FROM user_permissions AS p
                     WHERE p.user_id = u.id AND p.permission = 'manage-school-data');
   SELECT u.id, u.email, p.permission FROM users AS u
   JOIN user_permissions AS p ON p.user_id = u.id
   WHERE u.id = @petugas AND u.email = @email AND p.permission = 'manage-school-data';
   ```

3. Hasil `SELECT` terakhir harus tepat satu baris untuk petugas yang dipilih, termasuk jika izin sudah ada. Jika kosong atau salah, **jangan lanjut deploy**. Setelah kode terpasang, minta petugas masuk lewat `/admin/login` dan membuka **Data kelas** serta **Akun pengguna**. Jangan memakai data siswa asli untuk uji. Verifikasi dengan akun publikasi saja bahwa kedua menu tidak ada dan akses langsung ditolak.
4. Berikutnya petugas bisa memberi atau mencabut peran **Operator penyiapan** melalui **Akun pengguna → Ubah** atas mandat sekolah. Sebelum mengganti petugas, uji login penggantinya terlebih dahulu. Akun yang sedang dipakai tidak bisa mencabut izin penyiapannya sendiri. Jika semua petugas kehilangan akses, ulangi penunjukan terverifikasi di atas untuk satu akun, bukan membuka semua akses publikasi.