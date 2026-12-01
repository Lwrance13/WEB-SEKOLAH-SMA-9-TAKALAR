<?php

return [
    'name' => 'SMA Negeri 9 Takalar',
    'region' => 'Kabupaten Takalar, Sulawesi Selatan',
    'demo' => env('SITE_DEMO', false),
    'history' => null,
    // Transkripsi papan visi dan misi sekolah dari foto yang diserahkan tim.
    'vision' => 'Terwujudnya Lembaga Pendidikan yang Berkarakter, Unggul dan Berwawasan Global',
    'missions' => [
        'Membangun kualitas pembelajaran dengan mengintegrasikan nilai iman dan takwa serta nilai budaya, ilmu pengetahuan dan teknologi.',
        'Mewujudkan pembelajaran praktis, aktif, inovatif, kreatif, efektif dan menyenangkan untuk mengembangkan potensi keilmuan peserta didik.',
        'Menumbuhkembangkan semangat berprestasi kepada peserta didik dan seluruh warga sekolah baik dalam bidang akademik maupun non akademik dan berwawasan lingkungan sehingga mampu bersaing secara global.',
        'Mengedepankan pendidikan karakter melalui pembinaan akhlak dan budi pekerti serta memperkuat jiwa nasionalisme.',
        'Menanamkan kedisiplinan melalui budaya bersih, rapi, tertib, toleran dan budaya kerja.',
        'Menciptakan lingkungan sekolah yang aman, nyaman, tenteram, damai dalam semangat kekeluargaan.',
        'Membangun sistem manajemen sekolah berbasis IT.',
        'Menjalin hubungan yang harmonis antara sekolah dengan segenap stakeholder, orang tua/wali siswa, masyarakat, instansi dan lembaga terkait dalam rangka mewujudkan visi sekolah dimasa yang akan datang.',
    ],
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
