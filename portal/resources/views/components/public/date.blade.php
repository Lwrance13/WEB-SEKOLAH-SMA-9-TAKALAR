@props(['value', 'format' => 'D MMMM YYYY'])
@php($date = \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Makassar')->locale('id'))
<time datetime="{{ $date->toIso8601String() }}">{{ $date->isoFormat($format) }}</time>
