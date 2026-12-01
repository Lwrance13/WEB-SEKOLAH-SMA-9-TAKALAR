@php($date = \Illuminate\Support\Carbon::parse($item->published_at)->timezone('Asia/Makassar')->locale('id'))
<a class="notice" href="{{ route('public.pengumuman.show', $item->slug) }}">
    <span class="notice-date"><b>{{ $date->format('d') }}</b><small>{{ $date->isoFormat('MMM') }}</small></span>
    <span><h3>{{ $item->title }}</h3><p>{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $item->body), 110) }}</p></span><x-admin.icon name="arrow-up-right" />
</a>
