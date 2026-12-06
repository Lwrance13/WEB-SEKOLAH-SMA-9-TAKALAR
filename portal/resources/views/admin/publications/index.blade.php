@extends('layouts.admin')
@section('title', $selectedType ? config('admin.types')[$selectedType]['label'] : 'Semua konten')
@section('content')
<div class="admin-head">
    <div><h1>{{ $selectedType ? config('admin.types')[$selectedType]['label'] : 'Semua konten' }}</h1><p>Kelola publikasi yang tampil di situs sekolah.</p></div>
    <a class="btn btn-primary" href="{{ route('admin.publikasi.create', ['type' => $selectedType ?: 'announcement']) }}"><x-admin.icon name="plus" />Tambah konten</a>
</div>
<form class="filters" role="search" aria-label="Cari publikasi" method="GET" action="{{ route('admin.publikasi.index') }}">
    <div class="field filter-keyword">
        <label for="filter-q">Cari konten</label>
        <input id="filter-q" name="q" type="search" placeholder="Cari judul atau isi" enterkeyhint="search"
               maxlength="{{ \App\Support\PublicationSearch::MAX_LENGTH }}" value="{{ $keyword }}">
    </div>
    <div class="field">
        <label for="filter-type">Jenis</label>
        <select id="filter-type" name="type">
            <option value="">Semua jenis</option>
            @foreach(config('admin.types') as $type => $meta)
                <option value="{{ $type }}" @selected($selectedType === $type)>{{ $meta['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="filter-status">Status</label>
        <select id="filter-status" name="status">
            <option value="">Semua status</option>
            <option value="draft" @selected($selectedStatus === 'draft')>Draf</option>
            <option value="published" @selected($selectedStatus === 'published')>Terbit</option>
        </select>
    </div>
    <button class="btn btn-secondary" type="submit">Terapkan filter</button>
    <a class="text-link" href="{{ route('admin.publikasi.index') }}">Reset</a>
    <span class="count">{{ $daftar->total() }} konten</span>
</form>
@if($daftar->isEmpty())
    <div class="empty-admin">
        <x-admin.icon name="file-text" />
        @if($keyword !== '')
        <h2>Tidak ada hasil pencarian</h2>
        <p>Tidak ada konten yang cocok dengan kata kunci dan filter ini.</p>
        <a class="text-link" href="{{ route('admin.publikasi.index', array_filter(['type' => $selectedType, 'status' => $selectedStatus])) }}">Hapus kata kunci</a>
        @else
        <h2>Tidak ada konten</h2>
        <p>Belum ada konten yang cocok dengan filter ini.</p>
        <a class="btn btn-primary" href="{{ route('admin.publikasi.create', ['type' => $selectedType ?: 'announcement']) }}">Tambah konten</a>
        @endif
    </div>
@else
    <div class="table-card">
        <table>
            <caption class="sr-only">Daftar publikasi sekolah</caption>
            <thead><tr><th scope="col">Judul</th><th scope="col">Jenis</th><th scope="col">Status</th><th scope="col">Diperbarui</th><th scope="col">Tindakan</th></tr></thead>
            <tbody>
                @foreach($daftar as $item)
                    <tr>
                        <td><a class="title-link" href="{{ route('admin.publikasi.edit', $item->id) }}">{{ $item->title }}</a></td>
                        <td>{{ config('admin.types')[$item->type]['label'] }}</td>
                        <td>@include('admin.partials.badge')</td>
                        <td class="date-cell">{{ \Illuminate\Support\Carbon::parse($item->updated_at)->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</td>
                        <td>@include('admin.partials.actions')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="cards">
        @foreach($daftar as $item)
            <article class="content-card">
                <div class="content-card-top"><span>{{ config('admin.types')[$item->type]['label'] }}</span>@include('admin.partials.badge')</div>
                <h2><a href="{{ route('admin.publikasi.edit', $item->id) }}">{{ $item->title }}</a></h2>
                <p class="hint">Diperbarui {{ \Illuminate\Support\Carbon::parse($item->updated_at)->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</p>
                @include('admin.partials.actions')
            </article>
        @endforeach
    </div>
    {{ $daftar->links('admin.partials.pagination') }}
@endif
@endsection
