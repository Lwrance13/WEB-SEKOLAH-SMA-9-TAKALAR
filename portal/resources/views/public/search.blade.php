@extends('layouts.public')
@section('title', 'Pencarian')
@section('content')
<x-public.page-head title="Pencarian" intro="Cari pengumuman, berita, dan agenda mendatang berdasarkan judul atau isi." />
<div class="wrap page-body">
    <div class="list-narrow public-search">
        <form role="search" aria-label="Pencarian publikasi sekolah" method="GET" action="{{ route('public.cari') }}">
            <label for="search-q">Kata kunci</label>
            <div class="search-controls">
                <input id="search-q" name="q" type="search" enterkeyhint="search" placeholder="Contoh: ujian" value="{{ $keyword }}" maxlength="{{ \App\Support\PublicationSearch::MAX_LENGTH }}">
                <button type="submit" class="btn btn-primary">Cari</button>
            </div>
        </form>
        @if($results !== null)
            @if($results->total() === 0)
                <div class="empty"><h2>Tidak ada hasil untuk “{{ $keyword }}”</h2><p>Coba kata yang lebih singkat atau periksa kembali ejaannya.</p></div>
            @elseif($results->isEmpty())
                <div class="empty"><p>Halaman hasil ini tidak tersedia.</p><a class="text-link" href="{{ $results->url(1) }}">Kembali ke hasil pertama</a></div>
            @else
                <h2 class="search-count">{{ $results->total() }} hasil untuk “{{ $keyword }}”</h2>
                <ul class="search-results">
                    @foreach($results as $item)
                        @php($meta = config('admin.types')[$item->type])
                        <li>
                            <div class="meta"><span class="chip">{{ $meta['label'] }}</span>
                                @if($item->type === 'event')<span>Kegiatan: <x-public.date :value="$item->event_date" /></span>@else<x-public.date :value="$item->published_at" />@endif
                            </div>
                            <h3><a href="{{ route('public.'.$meta['path'].'.show', $item->slug) }}">{{ $item->title }}</a></h3>
                            <p>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->body), 150) }}</p>
                        </li>
                    @endforeach
                </ul>
                {{ $results->links('admin.partials.pagination') }}
            @endif
        @endif
    </div>
</div>
@endsection