<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PublicSearchTest extends TestCase
{
    use DatabaseTransactions;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = User::create(['name' => 'Penulis uji', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
    }

    private function item(string $type, string $title, string $body = 'Isi umum.', bool $draft = false, ?string $day = null, ?string $slug = null): Publication
    {
        $item = $this->author->publications()->make(compact('title', 'body'));
        $item->type = $type;
        $item->slug = $slug ?? 'uji-'.bin2hex(random_bytes(8));
        $item->status = $draft ? 'draft' : 'published';
        $item->published_at = $draft ? null : now();
        $item->event_date = $day;
        $item->saveOrFail();

        return $item;
    }

    public function test_reader_searches_all_three_types_by_title_or_body_and_never_counts_drafts(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-02 00:05', 'Asia/Makassar'));
        $notice = $this->item('announcement', 'Jadwal Ujian', slug: 'jadwal-bersama');
        $news = $this->item('news', 'Persiapan kelas', 'Besok ada ujian.', slug: 'jadwal-bersama');
        $event = $this->item('event', 'Ujian hari ini', day: '2027-02-02');
        $past = $this->item('event', 'Ujian kemarin', day: '2027-02-01');
        $draft = $this->item('news', 'Rencana internal', 'ujian belum diumumkan.', draft: true);
        $this->item('announcement', 'Kegiatan pramuka');

        $page = $this->get('/cari?q=%20UJIAn%20&status=draft')->assertOk()->assertSeeText('3 hasil')
            ->assertSee(route('public.berita.show', $news->slug))->assertSee(route('public.pengumuman.show', $notice->slug))
            ->assertSee(route('public.agenda.show', $event->slug))->assertSeeText($news->title)
            ->assertDontSee($draft->title)->assertDontSee($draft->body)->assertDontSee($draft->slug)->assertDontSee($past->title);
        self::assertSame([$event->id, $news->id, $notice->id], $page->viewData('results')->getCollection()->modelKeys());
        $this->assertGuest();
    }

    public function test_blank_keyword_has_no_results_and_a_draft_only_match_looks_like_no_match(): void
    {
        $published = $this->item('news', 'Judul terbit');
        $draft = $this->item('announcement', 'Judul privat', 'kataprivat', draft: true);
        $this->get('/')->assertOk()->assertSee(route('public.cari'));
        foreach (['/cari', '/cari?q=%20%20'] as $url) {
            $this->get($url)->assertOk()->assertSee('type="search"', false)->assertDontSeeText($published->title)
                ->assertDontSeeText('Tidak ada hasil')->assertViewHas('results', fn ($value) => $value === null);
        }
        foreach (['kataprivat', 'takditemukan'] as $q) {
            $this->get('/cari?q='.$q)->assertOk()->assertSeeText('Tidak ada hasil')->assertDontSee($draft->title)
                ->assertDontSee($draft->slug)->assertViewHas('results', fn ($list) => $list->total() === 0);
        }
    }

    public function test_pagination_keeps_literal_keyword_and_order_with_no_extra_matches(): void
    {
        $this->freezeTime();
        $first = $this->item('news', 'Target 50%_!');
        for ($i = 0; $i < 10; $i++) {
            $this->item('announcement', 'Laporan '.$i, 'Target 50%_!');
        }
        $this->item('news', 'Target 50AB!');
        $this->item('news', 'Target 50%_! internal', draft: true);
        $results = $this->get('/cari?q=50%25_%21')->assertOk()->assertSeeText('11 hasil')->viewData('results');
        self::assertCount(10, $results->items());
        $second = $this->get($results->nextPageUrl())->assertOk()->assertSeeText('Halaman 2 dari 2')->viewData('results');
        self::assertSame([$first->id], $second->getCollection()->modelKeys());
    }

    public function test_invalid_keyword_is_rejected(): void
    {
        foreach ([['lain'], str_repeat('a', 101)] as $q) {
            $this->get('/cari?'.http_build_query(['q' => $q]))->assertUnprocessable();
        }
    }
}