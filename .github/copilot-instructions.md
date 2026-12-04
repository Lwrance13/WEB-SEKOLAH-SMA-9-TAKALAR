# Petunjuk Copilot untuk repo SMA Negeri 9 Takalar

Balas dalam Bahasa Indonesia. Acuan produk: `PRD.md`. Pembagian tim: `README.md`.

## Tim dan tanggung jawab
- **Khaidir** — backend & database (`portal/app`, `portal/database`, `portal/routes`, tes). **Tugas aktif: [docs/backend-khaidir/tugas-terbaru.md](../docs/backend-khaidir/tugas-terbaru.md).** Baca dokumen itu dulu sebelum mengerjakan apa pun untuk Khaidir.
- **Yahya** — panel admin (`portal/resources/views/admin`, `portal/public/admin`).
- **Syahlan** — deploy InfinityFree (`docs/deploy-syahlan`, `deploy/infinityfree`).
- **Arfan** — testing.

Saat memberi langkah atau membuat perubahan, sebutkan bagian itu tanggung jawab siapa.

## Stack dan perintah
- Laravel 12 + Blade + MySQL, di folder `portal/`. Hosting uji coba: InfinityFree (tanpa terminal, tanpa cron, tanpa `migrate`).
- Tes: `cd portal; php vendor\bin\phpunit` (butuh `.env.testing` dan MySQL XAMPP). Gunakan `--filter NamaTes` untuk satu berkas.
- Tes memakai `DatabaseTransactions`, bukan `RefreshDatabase`.

## Aturan kode
- Logika data kelas/siswa/guru ada di `app/Attendance/SchoolRoster.php`. Bungkus perubahan dengan `DB::transaction` dan lempar `DomainException` untuk pesan ke pengguna.
- Halaman admin memakai layout `layouts.admin`, partial `admin.partials.feedback` dan `admin.partials.field-error`, ikon `<x-admin.icon name="..."/>`, dan CSS di `public/admin/admin.css`.
- Halaman admin harus enak dipakai di HP (390px) dan laptop (1366px).
- Hindari migration baru. Jika terpaksa, tulis langkah pemasangan manual untuk phpMyAdmin.
- Data contoh diberi label "demo". Jangan commit `.env`, `vendor`, dump database, `deploy/infinityfree/build/`, data siswa asli, atau kata sandi.
