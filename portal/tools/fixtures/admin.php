<?php

use Illuminate\Support\Carbon;

// Fixture tampilan saja, bukan seeder atau data sekolah resmi.
$rows = [
    [1, 'announcement', '[DEMO] Jadwal layanan perpustakaan', 'draft', 'jadwal-layanan-perpustakaan'],
    [2, 'announcement', '[DEMO] Pertemuan orang tua siswa kelas X', 'published', 'pertemuan-orang-tua-siswa-kelas-x'],
    [3, 'event', '[DEMO] Rapat komite sekolah', 'published', 'rapat-komite-sekolah'],
    [4, 'news', '[DEMO] Anggota pramuka menerima sertifikat', 'published', 'anggota-pramuka-menerima-sertifikat'],
    [5, 'announcement', '[DEMO] Pengembalian buku paket semester ganjil dan persiapan layanan perpustakaan untuk siswa kelas X, XI, dan XII', 'published', 'pengembalian-buku-paket'],
    [6, 'news', '[DEMO] Purna tugas pasukan pengibar bendera', 'published', 'purna-tugas-pasukan-pengibar-bendera'],
    [7, 'news', '[DEMO] Penyematan atribut kepada siswa baru', 'published', 'penyematan-atribut-kepada-siswa-baru'],
    [8, 'announcement', '[DEMO] Persiapan penilaian akhir semester', 'published', 'persiapan-penilaian'],
    [9, 'event', '[DEMO] Pembagian rapor semester ganjil', 'published', 'pembagian-rapor'],
    [10, 'event', '[DEMO] Latihan upacara yang sudah selesai', 'published', 'latihan-upacara-selesai'],
    [11, 'news', '[DEMO] Rencana kegiatan yang belum terbit', 'draft', 'rencana-kegiatan'],
    [12, 'event', '[DEMO] Rencana rapat yang belum terbit', 'draft', 'rencana-rapat'],
];

$photos = [
    4 => ['pramuka.jpg', 'Anggota pramuka dan pembina memegang sertifikat di halaman sekolah.'],
    6 => ['paskibra.jpg', 'Pasukan pengibar bendera berseragam merah putih bersama guru.'],
    7 => ['penyematan.jpg', 'Guru menyematkan atribut pada siswa baru.'],
];

return array_map(fn (array $row) => (object) [
    'id' => $row[0],
    'type' => $row[1],
    'title' => $row[2],
    'status' => $row[3],
    'slug' => $row[4],
    'body' => "[DEMO] Informasi kegiatan sekolah untuk siswa dan orang tua.\n\nHubungi operator sekolah untuk informasi lebih lanjut.",
    'published_at' => $row[3] === 'published' ? Carbon::parse('2026-11-27 08:00:00')->subDays($row[0]) : null,
    'updated_at' => Carbon::parse('2026-11-28 09:00:00')->subMinutes($row[0]),
    'event_date' => $row[1] === 'event' ? Carbon::today('Asia/Makassar')->addDays($row[0] === 10 ? -1 : $row[0]) : null,
    'location' => $row[1] === 'event' ? 'Aula sekolah' : null,
    'photo' => $photos[$row[0]][0] ?? null,
    'alt' => $photos[$row[0]][1] ?? null,
], $rows);
