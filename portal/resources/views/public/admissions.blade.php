@extends('layouts.public')
@section('title', 'Penerimaan siswa baru')
@php($internal = config('admissions.enabled') && !($frontendPreview ?? false))
@section('content')
<x-public.page-head title="Penerimaan siswa baru" intro="Informasi untuk calon siswa dan orang tua." />
<div class="wrap info-grid">
    <div class="info-main">
        @if($internal)
            <div class="card"><h2>Pendaftaran melalui portal</h2><p>Simulasi lokal, bukan pendaftaran resmi sekolah. Gunakan data contoh.</p>
                <div class="admission-links"><a class="btn btn-primary" href="{{ route('public.penerimaan.form') }}">Isi formulir pendaftaran</a>
                    <a class="btn btn-secondary" href="{{ route('public.penerimaan.status') }}">Cek status pendaftaran</a></div>
            </div>
        @elseif(!config('site.admission_url'))<x-public.pending>Jadwal dan tautan penerimaan belum dikonfirmasi. Pantau halaman Pengumuman untuk informasi resmi.</x-public.pending>@endif
        <section><h2>Alur pendaftaran</h2><ol class="steps">
            @foreach(($internal ? ['Isi formulir' => 'Masukkan nama, asal sekolah dan satu email kontak.', 'Simpan kode pribadi' => 'Salin kode setelah formulir terkirim. Jangan bagikan kepada orang lain.', 'Cek keputusan' => 'Petugas memeriksa formulir. Gunakan kode pribadi untuk melihat status tanpa login.'] : ['Pantau pengumuman' => 'Jadwal dan kuota diumumkan di halaman Pengumuman.', 'Siapkan dokumen' => 'Lengkapi persyaratan sesuai ketentuan resmi sekolah.', 'Daftar melalui tautan resmi' => 'Pendaftaran dilakukan di laman yang ditetapkan, bukan di situs ini.', 'Cek hasil dan daftar ulang' => 'Hasil seleksi dan jadwal daftar ulang diumumkan sekolah.']) as $title => $note)
                <li><span class="step-no">{{ $loop->iteration }}</span><div><b>{{ $title }}</b><p>{{ $note }}</p></div></li>
            @endforeach
        </ol></section>
        <section><h2>Jadwal</h2><table class="schedule"><tbody>@foreach(config('site.admission_schedule') as $label => $value)<tr><th scope="row">{{ $label }}</th><td>{{ $value ?? 'Menunggu jadwal resmi' }}</td></tr>@endforeach</tbody></table></section>
        <section><h2>Persyaratan</h2>
            @if(config('site.admission_requirements'))<p class="plain-text">{{ config('site.admission_requirements') }}</p>@else<x-public.pending>Daftar persyaratan dan dokumen akan dicantumkan setelah ditetapkan sekolah.</x-public.pending>@endif
        </section>
    </div>
    <aside class="side-stack">
        @if($internal)
        <div class="card"><h2>Untuk petugas</h2><p>Masuk sebagai operator penyiapan untuk melihat formulir dan mencatat keputusan.</p>
            <a class="btn btn-secondary" href="{{ route('admin.pendaftaran.index') }}">Buka panel pendaftaran</a></div>
        @endif
        @if(!$internal || config('site.admission_url'))
        <div class="card"><h2>Tautan pendaftaran resmi</h2>
            @if(config('site.admission_url'))
                <a class="btn btn-primary" href="{{ config('site.admission_url') }}" rel="noopener noreferrer">Buka pendaftaran<x-admin.icon name="external-link" /></a>
            @else<p>Tautan akan tersedia setelah ditetapkan sekolah.</p><span class="btn btn-disabled" aria-disabled="true">Belum tersedia</span>@endif
        </div>
        @endif
        <div class="card"><h2>Data pribadi</h2><p>{{ $internal ? 'Jangan mengirim NIK, NISN atau dokumen pribadi. Data formulir hanya bisa dilihat petugas berizin; kode pribadi hanya menampilkan status.' : 'Situs ini tidak menerima formulir, NISN, NIK, atau dokumen pribadi calon siswa.' }}</p></div>
    </aside>
</div>
@endsection
