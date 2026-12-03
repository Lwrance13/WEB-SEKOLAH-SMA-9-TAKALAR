<?php

namespace App\Actions;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

final class CreatePublication
{
    public function handle(User $author, array $data): bool
    {
        $item = new Publication([
            'title' => $data['title'], 'body' => $data['body'],
            'event_date' => $data['event_date'] ?? null, 'location' => $data['location'] ?? null,
        ]);
        $item->author()->associate($author);
        $item->type = $data['type'];
        $item->status = $data['status'];
        $item->published_at = $item->status === Publication::STATUS_PUBLISHED ? now() : null;

        $base = Str::slug($item->title);
        $base = $base === '' ? 'publikasi' : $base;
        for ($attempt = 1; ; $attempt++) {
            $suffix = match (true) {
                $attempt === 1 => '',
                $attempt <= 5 => '-'.$attempt,
                default => '-'.strtolower((string) Str::ulid()),
            };
            $item->slug = rtrim(mb_substr($base, 0, 255 - strlen($suffix)), '-').$suffix;

            // INSERT memutuskan keunikan (type, slug), termasuk bila dua operator menyimpan bersamaan.
            try {
                return $item->saveOrFail();
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt >= 8 || !str_contains($error->errorInfo[2] ?? '', 'publications_type_slug_unique')) {
                    throw $error;
                }
            }
        }
    }
}