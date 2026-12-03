<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use Illuminate\View\View;

final class HomeController
{
    private const PER_SECTION = 3;

    public function __invoke(): View
    {
        return view('public.home', [
            'pengumumanTerbaru' => Publication::publishedOfType(Publication::TYPE_ANNOUNCEMENT)
                ->latestPublishedFirst()->limit(self::PER_SECTION)->get(),
            'beritaTerbaru' => Publication::publishedOfType(Publication::TYPE_NEWS)
                ->latestPublishedFirst()->limit(self::PER_SECTION)->get(),
            'agendaTerdekat' => Publication::upcomingEvents()->limit(self::PER_SECTION)->get(),
        ]);
    }
}