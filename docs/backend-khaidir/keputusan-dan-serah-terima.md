# Lembar keputusan dan serah terima backend

MVP publikasi dapat diserahkan tanpa menunggu absensi. **T032 adalah daftar kesiapan, bukan bukti deployment. Pengiriman nyata ke wali tetap nonaktif.** Isi hasil hanya setelah pemeriksaan dilakukan atau pemilik keputusan memberi jawaban. Gunakan data sintetis; jangan lampirkan data pribadi, kredensial, isi konfigurasi privat, ekspor, atau salinan database.

Acuan: [rencana tugas](plan.md), [PRD §6–7 dan §9](../../PRD.md), [pembagian kerja](../../README.md), [setup dan kontrak portal](../../portal/README.md).

## T031 — Versi yang akan diserahkan

| Pertanyaan untuk tim | Penanggung jawab | Isian |
|---|---|---|
| Branch integrasi mana yang disepakati, dan SHA mana yang memuat backend lengkap? | Tim menentukan tujuan; Khaidir memeriksa isi commit | MVP: `backend/khaidir` → `frontend/yahya`, SHA `6710c90`; perluasan di `backend/khaidir-guru`. |
| Apakah diff hanya berisi kode, migration, tes, aset yang diizinkan, dan petunjuk yang diperlukan? Singkirkan berkas privat, `vendor`, dump dan ekspor dari usulan perubahan. | Khaidir | Diff MVP diperiksa: tidak ada `.env` privat, `vendor`, dump, atau ekspor. Izin foto tetap perlu konfirmasi sekolah sebelum publikasi eksternal. |
| Apakah kontrak rute, data tampilan dan form tetap cocok? Migration apa yang perlu dipasang dan bagaimana memulihkannya? | Yahya memeriksa kontrak; Khaidir menjelaskan migration kepada Syahlan | [Draft PR MVP #1](https://github.com/Lwrance13/WEB-SEKOLAH-SMA-9-TAKALAR/pull/1) berisi permintaan review dan petunjuk migration. Tinjauan manusia dan staging belum dikonfirmasi. |

Setelah tujuan jelas dan diff diperiksa, Khaidir dapat mengajukan PR dari `backend/khaidir`; jangan menimpa branch rekan atau melakukan force-push. SHA dasar geladi lokal bukan SHA rilis.

**Dua pemeriksaan rekan yang berbeda:**

| Tugas | Siapa dan apa yang harus dibuktikan | Tanggal · SHA · hasil aktual |
|---|---|---|
| T028 | Khaidir + Yahya: di Laravel/MySQL nyata, ulangi filter ke halaman kedua, Agenda tanpa tanggal dengan isian aman tetap terisi, dan edit pada URL yang sama tanpa JavaScript. Catat regresi preview asli terpisah; jangan melewati selektor yang gagal atau mengubah ekspektasi 501 agar tes lulus. [Catatan lokal](integrasi-T028.md) bukan uji bersama. | Yahya: lulus 3 Des 2026 di `6646903` ([hasil](integrasi-T028.md#hasil-uji-integrasi-sisi-yahya--3-desember-2026)) · Khaidir: ___ |
| T029 | Satu rekan selain penulis: ikuti [README portal](../../portal/README.md) dari clone bersih pada SHA backend, dengan DB dev dan tes lokal baru. Buktikan migration, login operator, dan tes tanpa meminjam `.env` atau `vendor`. | Nama: ___ · ___ |

## T032 — Pemeriksaan staging bersama Syahlan

1. **Syahlan:** cocokkan SHA terpasang dengan SHA yang diuji, dependensi dengan lockfile, HTTPS dari perangkat lain, dan web root `portal/public`. Pastikan debug, mode demo dan router preview mati; kunci aplikasi tetap, MySQL staging terpisah dari dev/tes, dan aset publik berizin. **Khaidir:** cocokkan skema sasaran serta daftar dan status migration. Jika sasaran meragukan, berhenti.
2. **Sebelum migration:** Syahlan menyimpan rilis aplikasi sebelumnya (artefak/SHA dan lockfile); Khaidir bersama Syahlan mencadangkan MySQL pada titik waktu yang sama. Simpan cadangan dengan akses terbatas di luar repo. **Uji pulih keduanya** di lingkungan terisolasi: pasang kembali rilis lama, pulihkan cadangan ke skema baru, lalu cocokkan status migration, jumlah baris, relasi penulis, login, dan satu URL publik. Bila hasil tidak cocok, tunda rilis. Jangan menimpa basis data aktif, mereset, atau mengisi ulang staging untuk meluluskan demo.
3. **Syahlan + Khaidir:** di SHA yang sama, ulangi [demo dua jendela T024](demo-T024.md) melalui HTTPS dari perangkat lain. Catat draf 404, terbit 200, ID/URL/isi tetap setelah restart aplikasi saja, edit di URL lama, tarik/hapus 404, dan logout mengunci panel. Cocokkan juga Berita, Agenda, Beranda, HP/laptop, dan setup dengan [PRD §7](../../PRD.md). Catat kegagalan, bukan hanya langkah yang lulus.

**Diisi sesudah uji:** tanggal/perangkat/SHA ___ · referensi cadangan rilis dan MySQL ___ · hasil uji pulih keduanya ___ · hasil PRD/kendala ___ · keputusan lanjut atau tunda oleh tim ___

## T033 — Usulan akun, penugasan, dan data historis

**Keputusan implementasi:** CLI internal, akun pribadi, penugasan guru–kelas bertanggal, dan mapel dipilih dari daftar aktif. Rincian implementasi dan prosedur dry-run/apply ada di [setup guru](setup-guru.md). Tabel berikut merupakan rancangan awal; untuk skema terpasang, rujuk migration. Penunjukan petugas, kalender sekolah, kebijakan akses setelah masa tugas dan persetujuan pengiriman tetap menjadi kewenangan sekolah.

| Peran | Boleh | Batas |
|---|---|---|
| Tamu | Membaca konten publik terbit | Tidak mendapat roster, absensi, rekap, atau ekspor |
| Operator publikasi | Mengelola publikasi, termasuk draf | Tidak otomatis boleh menyiapkan akun atau mengelola absensi |
| Operator penyiapan | Mengelola akun/master/penugasan sesuai mandat | Tidak otomatis boleh mengisi absensi, mengekspor, atau mengirim pesan |
| Guru | Menjadwalkan kelas tugasnya dengan mapel aktif; mengisi, mengoreksi dan merekap pertemuan tugasnya | Tidak membuat master atau penugasan; tidak mengelola publikasi |
| Operator berizin absensi | Memakai layar yang sama dengan akun sendiri, hanya untuk tindakan dan kelas yang diberikan | Bukan akses global; izin kontak dan pengiriman terpisah |

**Batas di server:** identitas berasal dari sesi. Untuk baca, tulis, rekap, ekspor dan notifikasi, batasi kueri pada penugasan sebelum menerapkan filter. Pilihan “semua”, filter kosong, atau perubahan ID kelas/mapel/pertemuan/siswa di URL maupun form tidak boleh memperluas akses. Tanpa penugasan, daftar kosong; permintaan langsung ke objek di luar lingkup ditolak.

| Tabel usulan (bukan migration) | Relasi dan aturan |
|---|---|
| `user_permissions`, `teaching_assignments` | Izin merujuk `users`; penugasan menghubungkan guru, `classes`, dan masa berlaku. `subjects` menyimpan daftar mapel aktif operator. `users` dan `publications` sudah ada; jangan campur absensi dengan publikasi. |
| `students`, `class_memberships` | Keanggotaan menghubungkan siswa dan kelas dengan tanggal mulai/akhir; pindah kelas menutup riwayat lama, bukan menimpanya. |
| `schedules`, `meetings`, `meeting_rosters` | Jadwal merujuk penugasan dan mapel; satu jadwal menghasilkan pertemuan bertanggal. Bekukan daftar peserta berdasarkan keanggotaan pada tanggal pertemuan. Pasangan pertemuan–siswa unik; laporan lama membaca snapshot ini, bukan kelas siswa sekarang. |
| `attendance_records`, `attendance_corrections` | Satu status per peserta roster. Koreksi merujuk catatan asal dan menyimpan nilai lama/baru, pelaku, waktu, alasan, serta versi. |
| `student_guardians`, `guardian_consents`, `notification_deliveries` | Relasi siswa–wali menyimpan status verifikasi; persetujuan terkait relasi dan kanal. Riwayat pengiriman merujuk penerima terverifikasi dan versi absensi. |

| Pertanyaan yang masih perlu dijawab | Pemilik jawaban | Keputusan/tanggal |
|---|---|---|
| Siapa boleh mengimpor, memberi/mencabut izin, dan menentukan masa tugas? Apakah penugasan cukup per guru–kelas atau harus mengikat mapel juga? Siapa boleh melihat atau mengoreksi riwayat setelah tugas berakhir? | Sekolah menunjuk operator; Khaidir dan Yahya mencocokkan aturan dengan form | ___ |
| Kalender semester mana yang berlaku? Pada libur, jadwal pengganti, atau rentang melewati semester, tolak atau jadwalkan ulang? Jangan lewati tanggal diam-diam. Jadwal sekali/mingguan yang valid langsung aktif tanpa approval. | Kurikulum sekolah; Khaidir menerapkan | ___ |
| Kapan sesi masuk hitungan? Usul: rekap harian/bulanan `Asia/Makassar` menghitung siswa-pertemuan setelah jam selesai; sesi berjalan/mendatang dan periode masa depan tampil sebagai jadwal di luar total. Pada sesi yang masuk hitungan, empat status + belum dicatat = total; kosong bukan Alpa. Layar dan ekspor memakai aturan yang sama. | Kurikulum sekolah menentukan batas; Khaidir dan Yahya menyamakan angka dan label | ___ |

## T045 — Syarat sebelum menghubungi wali

| Pertanyaan untuk sekolah | Pemilik jawaban yang diusulkan | Keputusan/tanggal |
|---|---|---|
| Kanal/provider mana, siapa menanggung biaya, status absensi mana yang layak diberitahukan, dan pada jam berapa WITA? | Pimpinan sekolah + operator | ___ |
| Siapa memverifikasi hubungan dan kontak wali, mencatat persetujuan per kanal, serta menangani pencabutan atau pergantian nomor? | Petugas data yang ditunjuk sekolah | ___ |
| Berapa lama kontak, persetujuan, audit, log pengiriman, ekspor dan cadangan disimpan? Siapa boleh membaca dan siapa memastikan penghapusan sesuai jadwal? | Sekolah menetapkan; Syahlan memeriksa penyimpanan | ___ |
| Jika absensi dikoreksi sebelum atau sesudah pesan terkirim, siapa membatalkan kandidat lama dan siapa boleh mengonfirmasi pemberitahuan koreksi? | Sekolah + penanggung jawab absensi | ___ |

Selama belum ada keputusan, gunakan simulasi lokal tanpa koneksi provider atau penerima nyata. Menyimpan absensi **tidak mengirim pesan**. Rancangan: sesudah konfirmasi eksplisit, server memeriksa ulang izin, status tersimpan, versi, persetujuan dan wali terverifikasi sebelum pengiriman. Server memilih penerima dan pesan tanpa catatan medis. Antrekan hanya setelah transaksi berhasil; pakai kunci unik per pertemuan–siswa–versi–penerima–kanal agar retry tidak menggandakan pesan. Batalkan kandidat usang; jika hasil provider tidak pasti, periksa status sebelum mencoba lagi. Masuk antrean atau timeout bukan bukti terkirim.

## T048 — Serah terima perluasan, terpisah dari MVP

Khaidir menyiapkan kasus sintetis di aplikasi nyata: dua guru berbeda penugasan, tamu, operator dengan/tanpa izin; jadwal mingguan dan bentrok guru/kelas; dua penyunting pada versi sama; koreksi beraudit; pindah kelas tanpa mengubah rekap lama; angka Excel/PDF sama dengan layar berizin; pencabutan persetujuan dan retry tanpa duplikat pada simulasi. Untuk tiap kasus catat **SHA, hasil harapan, hasil aktual dan bukti tersamarkan**. Fitur yang belum diuji tetap ditulis demikian.

**Untuk Syahlan:** [paket serah terima guru](serah-terima-guru.md) merinci migration, hasil uji lokal, kendala PDF, dan fungsi yang belum aktif. Tidak ada worker/provider pengiriman untuk dipasang. Penerimaan Syahlan dan uji staging belum tercatat; **pengiriman nyata belum diaktifkan**.