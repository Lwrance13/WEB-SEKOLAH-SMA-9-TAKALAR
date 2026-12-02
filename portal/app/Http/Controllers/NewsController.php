<?php

namespace App\Http\Controllers;

use App\Models\Publication;

final class NewsController extends PublishedArticleController
{
    protected function type(): string
    {
        return Publication::TYPE_NEWS;
    }
}