<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Publication extends Model
{
    public const TYPE_ANNOUNCEMENT = 'announcement';
    public const TYPE_NEWS = 'news';
    public const TYPE_EVENT = 'event';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    protected $attributes = ['status' => self::STATUS_DRAFT];

    // Jenis ditetapkan saat dibuat; penulis, slug dan transisi status dikendalikan server.
    protected $fillable = ['title', 'body', 'event_date', 'location'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'event_date' => 'date',
        ];
    }

    public function scopePublishedOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type)->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeMatchingKeyword(Builder $query, string $keyword): Builder
    {
        if ($keyword === '') {
            return $query;
        }

        // Cari potongan teks secara harfiah: %, _ dan ! dalam isian bukan pola SQL.
        $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return $query->where(static fn (Builder $match) => $match
            ->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("body LIKE ? ESCAPE '!'", [$pattern]));
    }

    public function scopeLatestPublishedFirst(Builder $query): Builder
    {
        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    public function scopeUpcomingEvents(Builder $query): Builder
    {
        return $query->publishedOfType(self::TYPE_EVENT)
            ->where('event_date', '>=', now('Asia/Makassar')->toDateString())
            ->orderBy('event_date')->orderBy('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}