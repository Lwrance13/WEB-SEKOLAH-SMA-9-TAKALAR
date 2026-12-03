<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use Illuminate\View\View;

abstract class PublishedArticleController
{
    abstract protected function type(): string;

    public function index(): View
    {
        $type = $this->type();
        $daftar = Publication::publishedOfType($type)->latestPublishedFirst()->paginate(10);

        return view('public.publications.index', compact('type', 'daftar'));
    }

    public function show(string $slug): View
    {
        $published = Publication::publishedOfType($this->type());
        $item = (clone $published)->where('slug', $slug)->firstOrFail();
        $lainnya = $published->whereKeyNot($item->getKey())->latestPublishedFirst()->limit(3)->get();

        return view('public.publications.show', compact('item', 'lainnya'));
    }
}