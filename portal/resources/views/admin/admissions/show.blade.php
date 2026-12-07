@extends('layouts.admin')
@section('title', 'Periksa pendaftaran')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.pendaftaran.index') }}">Pendaftaran siswa</a><span>/</span><span>Periksa formulir</span></nav>
<div class="admin-head"><div><h1>{{ $application->name }}</h1><p>Pendaftaran simulasi · {{ $application->created_at->format('d/m/Y') }}</p></div></div>
<div class="form-grid"><section class="panel"><h2>Data formulir</h2><dl class="status-list">
    <div><dt>Asal sekolah</dt><dd>{{ $application->previous_school }}</dd></div>
    <div><dt>Email kontak</dt><dd class="email-cell">{{ $application->email }}</dd></div>
    <div><dt>Status</dt><dd>{{ \App\Models\SchoolApplication::LABELS[$application->status] }}</dd></div>
</dl></section>
<section class="panel"><h2>Keputusan petugas</h2>
    @if($application->status === 'pending')
    <form method="POST" action="{{ route('admin.pendaftaran.decide', $application->id) }}" data-confirm="Simpan keputusan akhir untuk pendaftaran ini?">
        @csrf @method('PATCH')
        <div class="field"><label for="decision">Hasil pemeriksaan</label>
            <select id="decision" name="status" required><option value="">Pilih keputusan</option><option value="accepted">Diterima</option><option value="declined">Tidak diterima</option></select>
            <p class="hint">Keputusan langsung terlihat saat calon siswa mengecek status dan tidak dapat diubah dari panel.</p></div>
        <button class="btn btn-primary" type="submit">Simpan keputusan</button>
    </form>
    @else<p>Keputusan sudah dicatat pada {{ $application->reviewed_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA.</p>@endif
</section></div>
@endsection