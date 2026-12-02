<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class AnnouncementPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = User::create(['name' => 'Penulis uji', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
    }

    private function item(string $slug, string $type = 'announcement', ?string $at = '2026-12-01 09:00:00'): Publication
    {
        $item = $this->author->publications()->make(['title' => "Judul $type $slug", 'body' => "Isi $type $slug."]);
        $item->type = $type;
        $item->slug = $slug;
        $item->status = $at === null ? 'draft' : 'published';
        $item->published_at = $at;
        $item->saveOrFail();

        return $item;
    }

    public function test_list_is_empty_when_only_drafts_and_other_types_exist(): void
    {
        $draft = $this->item('belum-terbit', at: null);
        $news = $this->item('berita-saja', 'news');
        $this->get(route('public.pengumuman'))->assertOk()->assertViewIs('public.publications.index')
            ->assertViewHas('type', 'announcement')->assertViewHas('daftar', fn ($list) => $list instanceof LengthAwarePaginator && $list->total() === 0)
            ->assertSeeText('Belum ada pengumuman.')->assertDontSee($draft->title)->assertDontSee($draft->body)->assertDontSee($news->title);
        foreach ([$draft, $news] as $privateOrWrongType) {
            $this->get(route('public.pengumuman.show', $privateOrWrongType->slug))->assertNotFound()
                ->assertSeeText('Halaman tidak ditemukan')->assertDontSee($privateOrWrongType->title)->assertDontSee($privateOrWrongType->body);
        }
        $this->assertGuest('web');
    }

    public function test_public_list_paginates_only_published_announcements_by_publication_time_then_id(): void
    {
        $tied = [];
        for ($i = 1; $i <= 10; $i++) {
            $tied[] = $this->item('pengumuman-'.$i)->id;
        }
        $latest = $this->item('terbaru', at: '2026-12-02 09:00:00');
        $oldest = $this->item('terlama', at: '2026-11-30 09:00:00');
        $draft = $this->item('privat', at: null);
        $event = $this->item('agenda-lain', 'event');
        $expected = [$latest->id, ...array_reverse($tied), $oldest->id];

        $first = $this->get(route('public.pengumuman'))->assertOk()->assertSeeText($latest->title)
            ->assertSee(route('public.pengumuman.show', $latest->slug))->assertDontSee($draft->title)->assertDontSee($event->title);
        $page = $first->viewData('daftar');
        self::assertInstanceOf(LengthAwarePaginator::class, $page);
        self::assertSame(count($expected), $page->total());
        self::assertSame(array_slice($expected, 0, 10), $page->getCollection()->modelKeys());
        $first->assertSee($page->nextPageUrl());
        $second = $this->get($page->nextPageUrl())->assertOk()->assertSeeText($oldest->title)->assertDontSee($draft->body)->viewData('daftar');
        self::assertSame(array_slice($expected, 10), $second->getCollection()->modelKeys());
    }

    public function test_detail_uses_type_and_slug_escapes_text_and_shows_only_three_other_announcements(): void
    {
        $news = $this->item('jadwal', 'news');
        $active = $this->item('jadwal');
        $active->update(['title' => 'Jadwal <uji>', 'body' => "Teks <b>biasa</b>.\n\nPukul 09.00 WITA."]);
        $alone = $this->get(route('public.pengumuman.show', $active->slug))->assertOk()->assertViewIs('public.publications.show')
            ->assertViewHas('item', fn (Publication $found) => $found->is($active))->assertSee($active->title)
            ->assertSee('Teks <b>biasa</b>.')->assertDontSee('<b>biasa</b>', false)->assertSeeText('Pukul 09.00 WITA.')
            ->assertDontSee($news->body)->assertSeeText('Belum ada pengumuman lain.');
        self::assertTrue($alone->viewData('lainnya')->isEmpty());

        $draft = $this->item('privat', at: null);
        $latest = $this->item('paling-baru', at: '2026-12-02 08:00:00');
        $older = $this->item('lebih-lama', at: '2026-11-30 08:00:00');
        $a = $this->item('seri-a');
        $b = $this->item('seri-b');
        $detail = $this->get(route('public.pengumuman.show', $active->slug))->assertOk()
            ->assertSeeInOrder([$latest->title, $b->title, $a->title])->assertDontSee($older->title)
            ->assertDontSee($draft->title)->assertDontSee($draft->body)->assertDontSee($news->title);
        self::assertSame([$latest->id, $b->id, $a->id], $detail->viewData('lainnya')->modelKeys());
        $this->assertGuest('web');
    }
}