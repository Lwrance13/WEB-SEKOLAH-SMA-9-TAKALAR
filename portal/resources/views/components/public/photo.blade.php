@props(['item'])
@if($item->photo ?? null)
    <img {{ $attributes }} src="{{ asset('site/images/'.basename($item->photo)) }}" alt="{{ $item->alt ?? $item->title }}" loading="lazy">
@else
    <span {{ $attributes->class('no-photo') }} role="img" aria-label="Belum ada foto berita"><x-admin.icon name="newspaper" /></span>
@endif
