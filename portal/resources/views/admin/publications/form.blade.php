@extends('layouts.admin')
@php
    $editing = isset($item);
    $type = $editing ? $item->type : old('type', $selectedType);
    $eventDate = old('event_date', $editing && $item->event_date ? \Illuminate\Support\Carbon::parse($item->event_date)->format('Y-m-d') : '');
@endphp
@section('title', $editing ? 'Ubah konten' : 'Tambah konten')
@section('content')
<nav class="crumb" aria-label="Jejak halaman"><a href="{{ route('admin.publikasi.index') }}">Konten</a><span aria-hidden="true">/</span><span aria-current="page">{{ $editing ? 'Ubah' : 'Tambah' }}</span></nav>
<div class="admin-head">
    <div><h1>{{ $editing ? 'Ubah konten' : 'Tambah konten' }}</h1>
        <p>{{ $editing ? 'Simpan perubahan tanpa mengubah status publikasi.' : 'Judul, jenis, dan isi wajib diisi.' }}</p>
    </div>
</div>
<div class="form-grid">
    <form id="form-konten" class="panel" method="POST" action="{{ $editing ? route('admin.publikasi.update', $item->id) : route('admin.publikasi.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <div class="field">
            @if($editing)
                <span class="label">Jenis konten</span>
                <p class="static-type">{{ config('admin.types')[$item->type]['label'] }}</p>
                <input type="hidden" name="type" id="f-type" value="{{ $item->type }}">
            @else
                <label for="f-type">Jenis konten <span class="req">Wajib</span></label>
                <select id="f-type" name="type" required @error('type') aria-invalid="true" aria-describedby="galat-type" @enderror>
                    <option value="">Pilih jenis</option>
                    @foreach(config('admin.types') as $key => $meta)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $meta['label'] }}</option>
                    @endforeach
                </select>
            @endif
            @include('admin.partials.field-error', ['field' => 'type'])
        </div>
        <div class="field">
            <label for="f-title">Judul <span class="req">Wajib</span></label>
            <input id="f-title" name="title" type="text" required maxlength="160" value="{{ old('title', $item->title ?? '') }}"
                   aria-describedby="petunjuk-title @error('title') galat-title @enderror" @error('title') aria-invalid="true" @enderror>
            <p class="hint" id="petunjuk-title">{{ $editing ? 'Tautan publik tetap sama walau judul diubah.' : 'Tautan publik dibuat oleh server saat pertama disimpan.' }}</p>
            @include('admin.partials.field-error', ['field' => 'title'])
        </div>
        <div class="field">
            <label for="f-body">Isi <span class="req">Wajib</span></label>
            <textarea id="f-body" name="body" rows="10" required @error('body') aria-invalid="true" aria-describedby="galat-body" @enderror>{{ old('body', $item->body ?? '') }}</textarea>
            @include('admin.partials.field-error', ['field' => 'body'])
        </div>
        <fieldset class="event-fields" id="detail-agenda">
            <legend>Detail agenda</legend>
            <p class="hint">Tanggal wajib untuk Agenda. Isian ini tidak dipakai untuk jenis lain.</p>
            <div class="field">
                <label for="f-event_date">Tanggal kegiatan</label>
                <input id="f-event_date" name="event_date" type="date" value="{{ $eventDate }}" @required($type === 'event')
                       @error('event_date') aria-invalid="true" aria-describedby="galat-event_date" @enderror>
                @include('admin.partials.field-error', ['field' => 'event_date'])
            </div>
            <div class="field">
                <label for="f-location">Lokasi <span class="req">Opsional</span></label>
                <input id="f-location" name="location" type="text" maxlength="160" value="{{ old('location', $item->location ?? '') }}"
                       @error('location') aria-invalid="true" aria-describedby="galat-location" @enderror>
                @include('admin.partials.field-error', ['field' => 'location'])
            </div>
        </fieldset>
    </form>
    <aside class="panel publication-panel">
        <h2>{{ $editing ? 'Status publikasi' : 'Publikasi' }}</h2>
        @if($editing)
            @include('admin.partials.badge')
            <dl class="status-list">
                <div><dt>Diterbitkan</dt><dd>{{ $item->published_at ? \Illuminate\Support\Carbon::parse($item->published_at)->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA' : 'Belum terbit' }}</dd></div>
                <div><dt>Tautan publik</dt><dd>
                    @if($item->status === 'published')
                        <a href="{{ url(config('admin.types')[$item->type]['path'].'/'.$item->slug) }}">Lihat di situs publik</a>
                    @else
                        Aktif setelah diterbitkan
                    @endif
                </dd></div>
            </dl>
            <p class="hint">{{ $item->status === 'published' ? 'Perubahan yang disimpan langsung terlihat di situs publik.' : 'Perubahan tetap tersimpan sebagai draf.' }}</p>
        @else
            <p>Simpan sebagai draf untuk diperiksa dulu, atau terbitkan agar tampil di situs publik.</p>
        @endif
        <div class="side-actions">
            @if($editing)
                <button class="btn btn-primary" type="submit" form="form-konten"><x-admin.icon name="save" />Simpan perubahan</button>
                <form method="POST" data-status-change action="{{ route($item->status === 'published' ? 'admin.publikasi.unpublish' : 'admin.publikasi.publish', $item->id) }}">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-secondary btn-block" type="submit">{{ $item->status === 'published' ? 'Tarik ke draf' : 'Terbitkan' }}</button>
                </form>
                <p class="hint">Simpan perubahan isian sebelum mengubah status.</p>
            @else
                <button class="btn btn-primary" type="submit" form="form-konten" name="status" value="draft"><x-admin.icon name="save" />Simpan draf</button>
                <button class="btn btn-secondary" type="submit" form="form-konten" name="status" value="published"><x-admin.icon name="send" />Terbitkan</button>
            @endif
            <a class="btn btn-secondary" href="{{ route('admin.publikasi.index') }}">Batal</a>
        </div>
        @if($editing)
            <div class="danger-zone">
                <a class="btn btn-danger-ghost btn-block" href="{{ route('admin.publikasi.confirm-delete', $item->id) }}"
                   data-confirm-delete data-delete-title="{{ $item->title }}" data-delete-action="{{ route('admin.publikasi.destroy', $item->id) }}">Hapus konten</a>
            </div>
        @endif
        <p class="error-text" role="alert" id="galat-belum-disimpan" hidden>Simpan perubahan isian terlebih dahulu, atau muat ulang untuk membuang perubahan.</p>
    </aside>
</div>
@endsection
