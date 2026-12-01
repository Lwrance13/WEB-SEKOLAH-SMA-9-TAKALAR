@php($date = \Illuminate\Support\Carbon::parse($item->event_date)->locale('id'))
<a class="event" href="{{ route('public.agenda.show', $item->slug) }}">
    <span class="date-tile"><small>{{ $date->isoFormat('MMM') }}</small><b>{{ $date->format('d') }}</b></span>
    <span class="event-info"><h3 class="event-title">{{ $item->title }}</h3><span class="place"><x-admin.icon name="map-pin" />{{ $item->location ?: 'Lokasi menyusul' }}</span></span>
</a>
