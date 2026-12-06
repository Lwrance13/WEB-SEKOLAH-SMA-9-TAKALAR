<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use App\Support\PublicationSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PublicSearchController
{
    public function __invoke(Request $request): View
    {
        $keyword = PublicationSearch::keyword($request);
        $results = null;
        if ($keyword !== '') {
            // Aturan daftar publik berlaku juga pada jumlah hasil dan setiap halaman berikutnya.
            $results = Publication::query()->where('status', Publication::STATUS_PUBLISHED)
                ->where(static fn (Builder $q) => $q->where('type', '!=', Publication::TYPE_EVENT)
                    ->orWhere('event_date', '>=', now('Asia/Makassar')->toDateString()))
                ->matchingKeyword($keyword)->latestPublishedFirst()
                ->paginate(10, ['id', 'type', 'slug', 'title', 'body', 'published_at', 'event_date'])
                ->appends(['q' => $keyword]);
        }

        return view('public.search', compact('keyword', 'results'));
    }
}