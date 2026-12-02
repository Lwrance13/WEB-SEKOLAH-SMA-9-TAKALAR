# Lembar keputusan dan serah terima backend

MVP publikasi dapat diserahkan tanpa menunggu absensi. **T032 adalah daftar kesiapan, bukan bukti deployment. Pengiriman nyata ke wali tetap nonaktif.** Isi hasil hanya setelah pemeriksaan dilakukan atau pemilik keputusan memberi jawaban. Gunakan data sintetis; jangan lampirkan data pribadi, kredensial, isi konfigurasi privat, ekspor, atau salinan database.

Acuan: [rencana tugas](plan.md), [PRD §6–7 dan §9](../../PRD.md), [pembagian kerja](../../README.md), [setup dan kontrak portal](../../portal/README.md).

## T031 — Versi yang akan diserahkan

| Pertanyaan untuk tim | Penanggung jawab | Isian |
|---|---|---|
| Branch integrasi mana yang disepakati, dan SHA mana yang memuat backend lengkap? | Tim menentukan tujuan; Khaidir memeriksa isi commit | Tujuan: ___ · SHA: ___ |
| Apakah diff hanya berisi kode, migration, tes, aset yang diizinkan, dan petunjuk yang diperlukan? Singkirkan berkas privat, `vendor`, dump dan ekspor dari usulan perubahan. | Khaidir | Temuan: ___ |
| Apakah kontrak rute, data tampilan dan form tetap cocok? Migration apa yang perlu dipasang dan bagaimana memulihkannya? | Yahya memeriksa kontrak; Khaidir menjelaskan migration kepada Syahlan | Tinjauan: ___ · referensi PR: ___ |

Setelah tujuan jelas dan diff diperiksa, Khaidir dapat mengajukan PR dari `backend/khaidir`; jangan menimpa branch rekan atau melakukan force-push. SHA dasar geladi lokal bukan SHA rilis.

**Dua pemeriksaan rekan yang berbeda:**

| Tugas | Siapa dan apa yang harus dibuktikan | Tanggal · SHA · hasil aktual |
|---|---|---|
| T028 | Khaidir + Yahya: di Laravel/MySQL nyata, ulangi filter ke halaman kedua, Agenda tanpa tanggal dengan isian aman tetap terisi, dan edit pada URL yang sama tanpa JavaScript. Catat regresi preview asli terpisah; jangan melewati selektor yang gagal atau mengubah ekspektasi 501 agar tes lulus. [Catatan lokal](integrasi-T028.md) bukan uji bersama. | ___ |
| T029 | Satu rekan selain penulis: ikuti [README portal](../../portal/README.md) dari clone bersih pada SHA backend, dengan DB dev dan tes lokal baru. Buktikan migration, login operator, dan tes tanpa meminjam `.env` atau `vendor`. | Nama: ___ · ___ |

## T032 — Pemeriksaan staging bersama Syahlan

1. **Syahlan:** cocokkan SHA terpasang dengan SHA yang diuji, dependensi dengan lockfile, HTTPS dari perangkat lain, dan web root `portal/public`. Pastikan debug, mode demo dan router preview mati; kunci aplikasi tetap, MySQL staging terpisah dari dev/tes, dan aset publik berizin. **Khaidir:** cocokkan skema sasaran serta daftar dan status migration. Jika sasaran meragukan, berhenti.
2. **Sebelum migration:** Syahlan menyimpan rilis aplikasi sebelumnya (artefak/SHA dan lockfile); Khaidir bersama Syahlan mencadangkan MySQL pada titik waktu yang sama. Simpan cadangan dengan akses terbatas di luar repo. **Uji pulih keduanya** di lingkungan terisolasi: pasang kembali rilis lama, pulihkan cadangan ke skema baru, lalu cocokkan status migration, jumlah baris, relasi penulis, login, dan satu URL publik. Bila hasil tidak cocok, tunda rilis. Jangan menimpa basis data aktif, mereset, atau mengisi ulang staging untuk meluluskan demo.
3. **Syahlan + Khaidir:** di SHA yang sama, ulangi [demo dua jendela T024](demo-T024.md) melalui HTTPS dari perangkat lain. Catat draf 404, terbit 200, ID/URL/isi tetap setelah restart aplikasi saja, edit di URL lama, tarik/hapus 404, dan logout mengunci panel. Cocokkan juga Berita, Agenda, Beranda, HP/laptop, dan setup dengan [PRD §7](../../PRD.md). Catat kegagalan, bukan hanya langkah yang lulus.

**Diisi sesudah uji:** tanggal/perangkat/SHA ___ · referensi cadangan rilis dan MySQL ___ · hasil uji pulih keduanya ___ · hasil PRD/kendala ___ · keputusan lanjut atau tunda oleh tim ___
