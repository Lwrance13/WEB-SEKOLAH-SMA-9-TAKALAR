<?php

return [
    'name' => 'SMA Negeri 9 Takalar',
    'region' => 'Kabupaten Takalar, Sulawesi Selatan',
    'demo' => env('SITE_DEMO', false),
    'history' => null,
    'vision' => null,
    'principal' => null,
    'npsn' => null,
    'accreditation' => null,
    'address' => null,
    'phone' => null,
    'email' => null,
    'office_hours' => null,
    'map_url' => null,
    'admission_url' => null,
    'admission_requirements' => null,
    'admission_schedule' => [
        'Pendaftaran' => null,
        'Verifikasi berkas' => null,
        'Pengumuman hasil' => null,
        'Daftar ulang' => null,
    ],
    'stats' => [
        ['icon' => 'users', 'label' => 'Peserta didik', 'value' => null, 'note' => 'Kelas X sampai XII'],
        ['icon' => 'user-round', 'label' => 'Guru', 'value' => null, 'note' => 'Pendidik aktif'],
        ['icon' => 'briefcase', 'label' => 'Tenaga kependidikan', 'value' => null, 'note' => 'Tata usaha dan layanan'],
        ['icon' => 'door-open', 'label' => 'Rombongan belajar', 'value' => null, 'note' => 'Kelas reguler'],
        ['icon' => 'trophy', 'label' => 'Ekstrakurikuler', 'value' => null, 'note' => 'Kegiatan pengembangan diri'],
    ],
    // Galeri statis dari aset tim; tidak membutuhkan tabel atau unggah media.
    'activities' => [
        ['label' => 'Kegiatan', 'title' => 'Upacara bendera di halaman sekolah', 'photo' => 'upacara.jpg', 'alt' => 'Siswa berbaris dalam upacara di halaman sekolah.'],
        ['label' => 'Organisasi', 'title' => 'Pramuka bersama guru pembina', 'photo' => 'pramuka-tegak.jpg', 'alt' => 'Anggota pramuka bersama pembina di depan gedung kelas.'],
        ['label' => 'Organisasi', 'title' => 'Pramuka dan siswa setelah menerima sertifikat', 'photo' => 'pramuka-2.jpg', 'alt' => 'Anggota pramuka dan siswa berfoto sambil memegang sertifikat.'],
        ['label' => 'Kegiatan', 'title' => 'Penyematan atribut kepada siswa baru', 'photo' => 'penyematan.jpg', 'alt' => 'Guru menyematkan atribut pada siswa baru.'],
        ['label' => 'Organisasi', 'title' => 'Pasukan pengibar bendera sekolah', 'photo' => 'paskibra.jpg', 'alt' => 'Pasukan pengibar bendera berseragam merah putih bersama guru.'],
        ['label' => 'Kegiatan', 'title' => 'Apresiasi kegiatan kepramukaan', 'photo' => 'pramuka.jpg', 'alt' => 'Anggota pramuka dan pembina memegang sertifikat di halaman sekolah.'],
    ],
];
