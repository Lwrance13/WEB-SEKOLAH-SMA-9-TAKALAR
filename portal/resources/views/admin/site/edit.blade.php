@extends('layouts.admin')
@section('title', 'Situs publik')
@php($val = static fn (string $key) => old($key, $site[$key] ?? ''))
@section('content')
<div class="admin-head">
    <div><h1>Situs publik</h1><p>Isi halaman Beranda, Profil, Kontak, dan Penerimaan. Kolom yang dikosongkan tampil sebagai "menunggu konfirmasi".</p></div>
    <a class="btn btn-secondary" href="{{ route('public.home') }}" target="_blank" rel="noopener"><x-admin.icon name="external-link" />Buka situs</a>
</div>
<div class="form-grid">
    <form id="form-situs" class="panel site-form" method="POST" action="{{ route('admin.situs.update') }}">
        @csrf
        @method('PUT')

        <fieldset class="event-fields" id="beranda">
            <legend>Beranda: data sekolah</legend>
            <p class="hint">Angka yang tampil di bagian "Data sekolah" di Beranda.</p>
            <div class="field-row">
                @foreach($site['stats'] as $i => $stat)
                    <div class="field">
                        <label for="f-stat-{{ $i }}">{{ $stat['label'] }}</label>
                        <input id="f-stat-{{ $i }}" name="stats[{{ $i }}]" type="text" maxlength="30" inputmode="numeric" value="{{ old("stats.$i", $stat['value']) }}"
                               @error("stats.$i") aria-invalid="true" aria-describedby="galat-stats.{{ $i }}" @enderror>
                        @include('admin.partials.field-error', ['field' => "stats.$i"])
                    </div>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="event-fields" id="profil">
            <legend>Profil sekolah</legend>
            <div class="field">
                <label for="f-history">Sejarah singkat</label>
                <textarea id="f-history" name="history" rows="5" class="textarea-sm" maxlength="5000">{{ $val('history') }}</textarea>
                @include('admin.partials.field-error', ['field' => 'history'])
            </div>
            <div class="field">
                <label for="f-vision">Visi</label>
                <textarea id="f-vision" name="vision" rows="3" class="textarea-sm" maxlength="500">{{ $val('vision') }}</textarea>
                @include('admin.partials.field-error', ['field' => 'vision'])
            </div>
            <div class="field">
                <label for="f-missions">Misi</label>
                <textarea id="f-missions" name="missions" rows="8" class="textarea-sm" maxlength="6000" aria-describedby="petunjuk-missions">{{ old('missions', implode("\n", $site['missions'] ?? [])) }}</textarea>
                <p class="hint" id="petunjuk-missions">Satu butir misi per baris. Nomor dibuat otomatis.</p>
                @include('admin.partials.field-error', ['field' => 'missions'])
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="f-principal">Kepala sekolah</label>
                    <input id="f-principal" name="principal" type="text" maxlength="255" value="{{ $val('principal') }}">
                    @include('admin.partials.field-error', ['field' => 'principal'])
                </div>
                <div class="field">
                    <label for="f-npsn">NPSN</label>
                    <input id="f-npsn" name="npsn" type="text" inputmode="numeric" maxlength="8" value="{{ $val('npsn') }}" @error('npsn') aria-invalid="true" aria-describedby="galat-npsn" @enderror>
                    @include('admin.partials.field-error', ['field' => 'npsn'])
                </div>
                <div class="field">
                    <label for="f-accreditation">Akreditasi</label>
                    <input id="f-accreditation" name="accreditation" type="text" maxlength="30" placeholder="Contoh: A" value="{{ $val('accreditation') }}">
                    @include('admin.partials.field-error', ['field' => 'accreditation'])
                </div>
            </div>
        </fieldset>

        <fieldset class="event-fields" id="kontak">
            <legend>Kontak</legend>
            <div class="field">
                <label for="f-address">Alamat lengkap</label>
                <textarea id="f-address" name="address" rows="3" class="textarea-sm" maxlength="500">{{ $val('address') }}</textarea>
                @include('admin.partials.field-error', ['field' => 'address'])
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="f-phone">Telepon</label>
                    <input id="f-phone" name="phone" type="tel" maxlength="50" value="{{ $val('phone') }}" @error('phone') aria-invalid="true" aria-describedby="galat-phone" @enderror>
                    @include('admin.partials.field-error', ['field' => 'phone'])
                </div>
                <div class="field">
                    <label for="f-email">Email sekolah</label>
                    <input id="f-email" name="email" type="email" maxlength="254" value="{{ $val('email') }}" @error('email') aria-invalid="true" aria-describedby="galat-email" @enderror>
                    @include('admin.partials.field-error', ['field' => 'email'])
                </div>
            </div>
            <div class="field">
                <label for="f-office_hours">Jam layanan</label>
                <input id="f-office_hours" name="office_hours" type="text" maxlength="255" placeholder="Contoh: Senin–Jumat, 07.30–15.00 WITA" value="{{ $val('office_hours') }}">
                @include('admin.partials.field-error', ['field' => 'office_hours'])
            </div>
            <div class="field">
                <label for="f-map_url">Tautan Google Maps</label>
                <input id="f-map_url" name="map_url" type="url" maxlength="500" placeholder="https://maps.app.goo.gl/..." value="{{ $val('map_url') }}" @error('map_url') aria-invalid="true" aria-describedby="galat-map_url" @enderror>
                @include('admin.partials.field-error', ['field' => 'map_url'])
            </div>
        </fieldset>

        <fieldset class="event-fields" id="penerimaan">
            <legend>Penerimaan siswa baru</legend>
            <div class="field">
                <label for="f-admission_url">Tautan pendaftaran resmi</label>
                <input id="f-admission_url" name="admission_url" type="url" maxlength="500" placeholder="https://..." value="{{ $val('admission_url') }}"
                       aria-describedby="petunjuk-admission_url @error('admission_url') galat-admission_url @enderror" @error('admission_url') aria-invalid="true" @enderror>
                <p class="hint" id="petunjuk-admission_url">Jika diisi, tombol "Buka pendaftaran" muncul di halaman Penerimaan.</p>
                @include('admin.partials.field-error', ['field' => 'admission_url'])
            </div>
            <div class="field-row">
                @foreach($site['admission_schedule'] as $label => $value)
                    <div class="field">
                        <label for="f-schedule-{{ $loop->index }}">{{ $label }}</label>
                        <input id="f-schedule-{{ $loop->index }}" name="admission_schedule[{{ $loop->index }}]" type="text" maxlength="255" placeholder="Contoh: 2–6 Juni 2027" value="{{ old('admission_schedule.'.$loop->index, $value) }}">
                        @include('admin.partials.field-error', ['field' => 'admission_schedule.'.$loop->index])
                    </div>
                @endforeach
            </div>
            <div class="field">
                <label for="f-admission_requirements">Persyaratan</label>
                <textarea id="f-admission_requirements" name="admission_requirements" rows="5" class="textarea-sm" maxlength="5000">{{ $val('admission_requirements') }}</textarea>
                @include('admin.partials.field-error', ['field' => 'admission_requirements'])
            </div>
        </fieldset>
    </form>
    <aside class="panel publication-panel">
        <h2>Simpan perubahan</h2>
        <p>Perubahan langsung tampil untuk semua pengunjung.</p>
        <div class="side-actions">
            <button class="btn btn-primary" type="submit" form="form-situs"><x-admin.icon name="save" />Simpan perubahan</button>
        </div>
        <nav class="site-jump" aria-label="Bagian formulir">
            <h2>Bagian</h2>
            <a href="#beranda">Beranda</a>
            <a href="#profil">Profil sekolah</a>
            <a href="#kontak">Kontak</a>
            <a href="#penerimaan">Penerimaan</a>
        </nav>
        <p class="hint">Berita, Pengumuman, dan Agenda diatur di menu masing-masing.</p>
    </aside>
</div>
@endsection
