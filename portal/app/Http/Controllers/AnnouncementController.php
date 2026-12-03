<?php

namespace App\Http\Controllers;

use App\Models\Publication;

final class AnnouncementController extends PublishedArticleController
{
    protected function type(): string
    {
        return Publication::TYPE_ANNOUNCEMENT;
    }
}