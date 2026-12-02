<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use Illuminate\View\View;

final class AgendaController
{
    public function index(): View
    {
        return view('public.publications.index', [
            'type' => Publication::TYPE_EVENT,
            'daftar' => Publication::upcomingEvents()->paginate(10),
        ]);
    }

    public function show(string $slug): View
    {
        // Tautan arsip tetap berlaku; hanya daftar dan rekomendasi yang dibatasi mulai hari ini.
        $item = Publication::publishedOfType(Publication::TYPE_EVENT)->where('slug', $slug)->firstOrFail();
        $lainnya = Publication::upcomingEvents()->whereKeyNot($item->getKey())->limit(3)->get();

        return view('public.publications.show', compact('item', 'lainnya'));
    }
}