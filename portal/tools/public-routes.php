<?php

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

View::share('frontendPreview', true);

// Adapter fixture hanya untuk pratinjau. Khaidir menggantinya dengan kueri MySQL.
$publicItems = function (Request $request, string $type) {
    $items = collect(require __DIR__.'/fixtures/admin.php')
        ->where('type', $type)->where('status', 'published');
    if ($request->query('scenario') === 'empty') {
        return collect();
    }
    if ($request->query('scenario') === 'one') {
        $items = $items->take(1);
    }
    if ($type === 'event') {
        return $items->filter(fn ($item) => $item->event_date->toDateString() >= Carbon::today('Asia/Makassar')->toDateString())
            ->sortBy('event_date')->values();
    }
    return $items->sortByDesc('published_at')->values();
};

Route::get('/', function (Request $request) use ($publicItems) {
    return view('public.home', [
        'beritaTerbaru' => $publicItems($request, 'news')->take(3),
        'pengumumanTerbaru' => $publicItems($request, 'announcement')->take(3),
        'agendaTerdekat' => $publicItems($request, 'event')->take(3),
    ]);
})->name('public.home');

Route::get('/cari', function (Request $request) use ($publicItems) {
    $keyword = \App\Support\PublicationSearch::keyword($request);
    $results = null;
    if ($keyword !== '') {
        $items = collect(array_keys(config('admin.types')))->flatMap(fn ($type) => $publicItems($request, $type))
            ->filter(fn ($item) => mb_stripos($item->title, $keyword) !== false || mb_stripos($item->body, $keyword) !== false)
            ->sortBy([['published_at', 'desc'], ['id', 'desc']])->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $results = new LengthAwarePaginator($items->forPage($page, 10)->values(), $items->count(), 10, $page, ['path' => $request->url()]);
        $results->appends(['q' => $keyword, 'scenario' => $request->query('scenario')]);
    }

    return view('public.search', compact('keyword', 'results'));
})->name('public.cari');

foreach (['profil' => 'profile', 'kontak' => 'contact', 'penerimaan' => 'admissions'] as $path => $view) {
    Route::view('/'.$path, 'public.'.$view)->name('public.'.$path);
}

foreach (config('admin.types') as $type => $meta) {
    Route::get('/'.$meta['path'], function (Request $request) use ($publicItems, $type) {
        $items = $publicItems($request, $type);
        $page = max(1, (int) $request->query('page', 1));
        $daftar = new LengthAwarePaginator($items->forPage($page, 2)->values(), $items->count(), 2, $page, ['path' => $request->url(), 'query' => $request->query()]);
        return view('public.publications.index', ['type' => $type, 'daftar' => $daftar]);
    })->name('public.'.$meta['path']);

    Route::get('/'.$meta['path'].'/{slug}', function (Request $request, string $slug) use ($publicItems, $type) {
        $item = collect(require __DIR__.'/fixtures/admin.php')->first(
            fn ($candidate) => $candidate->type === $type && $candidate->slug === $slug && $candidate->status === 'published'
        );
        abort_if(!$item, 404);
        return view('public.publications.show', [
            'item' => $item,
            'lainnya' => $publicItems($request, $type)->where('id', '!=', $item->id)->take(3),
        ]);
    })->name('public.'.$meta['path'].'.show');
}
