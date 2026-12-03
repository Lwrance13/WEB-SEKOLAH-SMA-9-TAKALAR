<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PublicationModelTest extends TestCase
{
    use DatabaseTransactions;

    private function author(): User
    {
        return User::create([
            'name' => 'Penulis Uji',
            'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ]);
    }

    private function draft(User $author, string $type, string $slug): Publication
    {
        $publication = new Publication(['title' => 'Judul awal', 'body' => 'Isi awal.']);
        $publication->type = $type;
        $publication->slug = $slug;
        $publication->author()->associate($author);
        $publication->save();

        return $publication;
    }

    public function test_a_draft_has_one_author_and_the_inverse_relation_only_returns_their_publications(): void
    {
        $author = $this->author();
        $draft = $this->draft($author, Publication::TYPE_ANNOUNCEMENT, 'pengumuman-uji');
        $this->draft($this->author(), Publication::TYPE_NEWS, 'berita-penulis-lain');

        self::assertSame('draft', $draft->status);
        $draft->refresh();
        self::assertSame('draft', $draft->status);
        self::assertSame('announcement', $draft->type);
        self::assertNull($draft->published_at);
        self::assertNull($draft->event_date);
        self::assertTrue($draft->author->is($author));
        self::assertSame([$draft->getKey()], $author->publications()->get()->modelKeys());
    }

    public function test_a_published_event_retains_its_calendar_date_and_publication_time(): void
    {
        $event = $this->draft($this->author(), Publication::TYPE_EVENT, 'agenda-uji');
        $event->fill(['event_date' => '2026-12-03', 'location' => 'Aula']);
        $event->status = Publication::STATUS_PUBLISHED;
        $event->published_at = '2026-12-02 23:59:58';
        $event->save();
        $event->refresh();

        self::assertSame('event', $event->type);
        self::assertSame('published', $event->status);
        self::assertSame('Aula', $event->location);
        self::assertInstanceOf(CarbonInterface::class, $event->event_date);
        self::assertSame('2026-12-03 00:00:00', $event->event_date->toDateTimeString());
        self::assertInstanceOf(CarbonInterface::class, $event->published_at);
        self::assertSame('2026-12-02 23:59:58', $event->published_at->toDateTimeString());
    }

    public function test_editable_fields_cannot_overwrite_server_controlled_attributes(): void
    {
        $author = $this->author();
        $item = $this->draft($author, Publication::TYPE_NEWS, 'berita-asli');
        $id = $item->getKey();
        $item->update([
            'title' => 'Judul baru', 'body' => 'Isi baru.',
            'author_id' => $this->author()->getKey(), 'type' => 'event', 'slug' => 'slug-lain',
            'status' => 'published', 'published_at' => '2026-12-02 09:00:00', 'id' => $id + 100,
        ]);

        $saved = Publication::findOrFail($id);
        self::assertSame('Judul baru', $saved->title);
        self::assertSame('Isi baru.', $saved->body);
        self::assertTrue($saved->author->is($author));
        self::assertSame('news', $saved->type);
        self::assertSame('berita-asli', $saved->slug);
        self::assertSame('draft', $saved->status);
        self::assertNull($saved->published_at);
    }

    public function test_two_types_can_share_a_slug_but_a_second_item_of_the_same_type_cannot(): void
    {
        $author = $this->author();
        $slug = 'slug-'.bin2hex(random_bytes(8));
        $announcement = $this->draft($author, Publication::TYPE_ANNOUNCEMENT, $slug);
        $news = $this->draft($author, Publication::TYPE_NEWS, $slug);
        self::assertNotSame($announcement->getKey(), $news->getKey());

        $this->expectException(UniqueConstraintViolationException::class);
        $this->draft($author, Publication::TYPE_NEWS, $slug);
    }
}