# Akun latihan lokal

Di folder `portal`, pastikan `.env` menunjuk ke database latihan lokal, pasang dependency dari lockfile, dan jalankan `php artisan migrate`. Lalu jalankan `php artisan demo:accounts` sekali. Simpan dua sandi yang muncul secara privat: tiap instalasi mendapat sandi berbeda. Perintah tidak dijalankan otomatis dan tidak mengganti akun lama.

| Halaman | Nama | Email |
|---|---|---|
| `/admin/login` | Operator Demo | `operator@example.test` |
| `/guru/login` | Guru Demo | `guru@example.test` |

Guru dapat login, tetapi belum memiliki kelas. Untuk menambahkan penugasan sintetis lihat [setup guru](../docs/backend-khaidir/setup-guru.md). Push kode tidak membuat akun pada database hosting; koordinasikan setup hosting dengan Syahlan tanpa mengunggah sandi atau dump ke GitHub.