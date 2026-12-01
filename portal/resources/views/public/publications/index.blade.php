@extends('layouts.public')
@php($meta = config('admin.types')[$type])
@section('title', $meta['label'])
@section('content')
<x-public.page-head :title="$meta['label']" :intro="['news' => 'Kabar kegiatan siswa dan guru, diurutkan dari yang terbaru.', 'announcement' => 'Informasi resmi untuk siswa dan orang tua, diurutkan dari yang terbaru.', 'event' => 'Kegiatan sekolah mendatang, diurutkan dari tanggal terdekat.'][$type]" />
<div class="wrap page-body">
    @if($daftar->isEmpty())
        <x-public.empty :type="$type" />
    @elseif($type === 'news')
        <div class="news-grid">
            @foreach($daftar as $item)
                <a class="news-card" href="{{ route('public.berita.show', $item->slug) }}"><x-public.photo :item="$item" /><span class="meta"><x-public.date :value="$item->published_at" /><x-public.demo /></span><h2>{{ $item->title }}</h2><p>{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $item->body), 130) }}</p></a>
            @endforeach
        </div>
    @else
        <section class="list-narrow" aria-label="{{ $meta['label'] }} terbit">
            @if($type === 'event')<p class="list-note"><x-admin.icon name="clock" />Jadwal kegiatan mengikuti waktu Makassar (WITA).</p>@endif
            @foreach($daftar as $item)
                @include($type === 'announcement' ? 'public.partials.notice' : 'public.partials.event')
            @endforeach
        </section>
    @endif
    {{ $daftar->links('admin.partials.pagination') }}
</div>
@endsection
