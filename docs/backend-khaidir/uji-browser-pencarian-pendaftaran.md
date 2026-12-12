# Uji browser pencarian dan pendaftaran — 12 Desember 2026

**Hasil: alur pengguna lulus di kedua ukuran; satu galat konsol masih terbuka.** Diuji pada aplikasi Laravel lokal, branch `fitur/pendaftaran-siswa` di `735ff4f`, dengan Chrome headless 159.0.8154.58 dan MySQL dev lokal. HP adalah emulasi viewport dan sentuhan, bukan perangkat fisik. Pengunjung, operator publikasi dan operator penyiapan menggunakan sesi terpisah.

| Skenario | HP 390 × 844 | Laptop 1366 × 768 |
|---|---|---|
| Dari Beranda buka menu Cari; cari kata yang sama pada satu konten terbit dan satu draf | Satu hasil terbit; draf tidak ditampilkan | Sama |
| Buka detail hasil, gunakan tombol Kembali browser, lalu cari kata yang tidak cocok | Kata kunci sebelumnya tetap ada; pesan tanpa hasil tampil | Sama |
| Operator mencari dengan kata kunci + jenis Pengumuman + status Draf | Hanya draf yang cocok ditampilkan | Sama |
| Kirim formulir, simpan kode satu kali dan cek dari sesi pengunjung lain | Status awal Menunggu pemeriksaan | Sama |
| Operator penyiapan membuka formulir lalu menyimpan keputusan; pengunjung memeriksa kembali dengan kode | Diterima | Tidak diterima |
| Privasi dan tata letak | Hasil cek tidak menampilkan nama calon atau menyertakan kode di URL; tidak ada gulir horizontal pada halaman yang diperiksa | Sama |

Formulir kosong dan hasil pencarian juga diperiksa secara visual di kedua ukuran. Akun, publikasi dan pendaftaran sintetis yang dibuat oleh pengujian sudah dibersihkan. Tidak ada perubahan pada hosting. Ini bukan uji perangkat fisik atau persetujuan tim untuk rilis.

## Temuan yang perlu ditindaklanjuti

Di kedua ukuran, Chrome melaporkan `InvalidStateError: Transition was aborted because of invalid state. Page already revealed` pada `/cari`, meskipun navigasi dan form tetap berfungsi. Untuk memeriksa: buka Cari dari Beranda, cari kata yang menghasilkan publikasi, buka detailnya, gunakan Kembali, lalu cari kata lain. Amati konsol dan hasil yang tampil. Pada perbandingan sementara tanpa opt-in View Transitions di seluruh halaman alur, pesan tidak muncul; perubahan terbatas pada halaman pencarian belum cukup. Animasi situs tidak dinonaktifkan dan pemeriksaan konsol **belum dinyatakan lulus**. Langkah berikutnya: bandingkan pada Chrome interaktif sebelum memutuskan perubahan animasi bersama.