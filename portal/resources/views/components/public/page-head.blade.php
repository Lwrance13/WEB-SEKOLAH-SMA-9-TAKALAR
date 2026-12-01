@props(['title', 'intro' => null, 'parent' => null, 'parentUrl' => null])
<section class="page-head"><div class="wrap">
    <nav class="crumb" aria-label="Jejak halaman">
        <a href="{{ route('public.home') }}">Beranda</a><x-admin.icon name="chevron-right" />
        @if($parent)<a href="{{ $parentUrl }}">{{ $parent }}</a><x-admin.icon name="chevron-right" />@endif
        <span aria-current="page">{{ $title }}</span>
    </nav>
    <h1>{{ $title }}</h1>@if($intro)<p>{{ $intro }}</p>@endif
</div></section>
