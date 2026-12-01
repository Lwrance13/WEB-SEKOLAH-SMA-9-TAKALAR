@extends('layouts.admin')
@section('title', 'Konfirmasi hapus')
@section('content')
<section class="panel delete-page" aria-labelledby="konfirmasi-judul">
    <span class="dialog-icon"><x-admin.icon name="trash-2" /></span>
    <h1 id="konfirmasi-judul">Hapus konten ini?</h1>
    <p><strong>{{ $item->title }}</strong> akan hilang dari panel dan situs publik. Tindakan ini tidak bisa dibatalkan.</p>
    <form method="POST" action="{{ route('admin.publikasi.destroy', $item->id) }}">
        @csrf
        @method('DELETE')
        <div class="dialog-actions">
            <a class="btn btn-secondary" href="{{ route('admin.publikasi.index') }}">Batal</a>
            <button class="btn btn-danger" type="submit">Hapus</button>
        </div>
    </form>
</section>
@endsection
