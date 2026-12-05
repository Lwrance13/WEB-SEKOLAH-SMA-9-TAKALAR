@extends('layouts.public')
@php($meta = config('admin.types')[$item->type])
@section('title', $item->title)
@section('operator-edit', route('admin.publikasi.edit', $item->id))
@section('content')
<x-public.page-head :title="$item->title" :parent="$meta['label']" :parent-url="route('public.'.$meta['path'])" />
<div class="wrap detail-grid">
    <article>
        <div class="article-meta"><span class="chip"><x-admin.icon :name="$meta['icon']" />{{ $meta['label'] }}</span><span>Diterbitkan <x-public.date :value="$item->published_at" /></span><x-public.demo /></div>
        @if($item->type === 'event')
            <dl class="event-facts"><div><dt>Tanggal kegiatan</dt><dd><x-public.date :value="$item->event_date" format="dddd, D MMMM YYYY" /></dd></div><div><dt>Lokasi</dt><dd>{{ $item->location ?: 'Akan diumumkan' }}</dd></div></dl>
        @endif
        @if($item->photo ?? null)<x-public.photo :item="$item" class="article-photo" />@endif
        <div class="prose">@foreach(preg_split('/\R{2,}/u', $item->body) as $paragraph)<p>{{ $paragraph }}</p>@endforeach</div>
        <a class="text-link" href="{{ route('public.'.$meta['path']) }}"><x-admin.icon name="arrow-left" />Kembali ke {{ strtolower($meta['label']) }}</a>
    </article>
    <aside class="related" aria-labelledby="lainnya"><h2 id="lainnya">{{ $meta['label'] }} lainnya</h2>
        @forelse($lainnya as $other)
            <a href="{{ route('public.'.$meta['path'].'.show', $other->slug) }}"><b>{{ $other->title }}</b><small><x-public.date :value="$other->type === 'event' ? $other->event_date : $other->published_at" /></small></a>
        @empty
            <p class="muted">Belum ada {{ strtolower($meta['label']) }} lain.</p>
        @endforelse
    </aside>
</div>
@endsection
