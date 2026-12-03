<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class AgendaPublicationTest extends TestCase
{
    use DatabaseTransactions;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 15:59:59', 'UTC')); // 23:59:59 WITA.
        $this->author = User::create(['name' => 'Penulis uji Agenda', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
    }

    private function item(string $slug, ?string $date, string $status = 'published', string $type = 'event'): Publication
    {
        $item = $this->author->publications()->make(['title' => "Judul $type: $slug", 'body' => "Isi $type: $slug.", 'event_date' => $date]);
        $item->slug = $slug;
        $item->type = $type;
        $item->status = $status;
        $item->published_at = $status === 'published' ? now()->subDay() : null;
        $item->saveOrFail();

        return $item;
    }

    public function test_list_and_home_change_at_midnight_wita_but_a_published_detail_remains_readable(): void
    {
        $past = $this->item('kemarin', '2026-11-30');
        $later = $this->item('lusa', '2026-12-03');
        $today = $this->item('hari-ini', '2026-12-01');
        $a = $this->item('besok-a', '2026-12-02');
        $b = $this->item('besok-b', '2026-12-02');
        $draft = $this->item('belum-terbit', '2026-12-02', 'draft');
        $index = route('public.agenda');
        $list = $this->get($index)->assertOk()->assertViewIs('public.publications.index')->assertViewHas('type', 'event')
            ->assertSeeInOrder([$today->title, $a->title, $b->title, $later->title])->assertDontSee($past->title)->assertDontSee($draft->title);
        self::assertSame([$today->id, $a->id, $b->id, $later->id], $list->viewData('daftar')->getCollection()->modelKeys());
        self::assertSame([$today->id, $a->id, $b->id], $this->get(route('public.home'))->assertOk()->viewData('agendaTerdekat')->modelKeys());

        $this->travelTo(Carbon::parse('2026-12-01 16:00:00', 'UTC'));
        $url = route('public.agenda.show', $today->slug);
        $list = $this->get($index)->assertOk()->assertDontSee($url)->assertDontSee($today->title);
        self::assertSame([$a->id, $b->id, $later->id], $list->viewData('daftar')->getCollection()->modelKeys());
        $home = $this->get(route('public.home'))->assertOk()->assertDontSee($url);
        self::assertSame([$a->id, $b->id, $later->id], $home->viewData('agendaTerdekat')->modelKeys());
        $this->get($url)->assertOk()->assertViewIs('public.publications.show')->assertSeeText($today->title)->assertSeeText($today->body)
            ->assertSeeText('1 Desember 2026')->assertSeeText('Akan diumumkan');
        $this->assertGuest('web');
    }

    public function test_detail_matches_event_type_and_related_links_are_the_next_three_other_published_events(): void
    {
        $news = $this->item('festival', null, type: 'news');
        $active = $this->item('festival', '2026-12-01');
        $active->update(['location' => 'Aula sekolah']);
        $past = $this->item('lampau', '2026-11-30');
        $draft = $this->item('privat', '2026-12-01', 'draft');
        $fourth = $this->item('keempat', '2026-12-04');
        $a = $this->item('pertama', '2026-12-01');
        $b = $this->item('kedua', '2026-12-02');
        $c = $this->item('ketiga', '2026-12-02');
        $detail = $this->get(route('public.agenda.show', $active->slug))->assertOk()->assertSeeText($active->body)->assertSeeText('Aula sekolah')
            ->assertDontSee($news->body)->assertSeeInOrder([$a->title, $b->title, $c->title])
            ->assertDontSee($past->title)->assertDontSee($draft->title)->assertDontSee($fourth->title);
        self::assertSame([$a->id, $b->id, $c->id], $detail->viewData('lainnya')->modelKeys());
        $this->get(route('public.agenda.show', $draft->slug))->assertNotFound()->assertDontSee($draft->body);
        $this->get(route('public.berita.show', $news->slug))->assertOk()->assertSeeText($news->body)->assertDontSee($active->body);
        $active->deleteOrFail();
        $this->get(route('public.agenda.show', $news->slug))->assertNotFound()->assertDontSee($news->body);
    }

    public function test_list_returns_empty_state_and_paginates_only_eligible_events(): void
    {
        $index = route('public.agenda');
        $this->item('lampau', '2026-11-30');
        $this->item('draf', '2026-12-01', 'draft');
        $this->get($index)->assertOk()->assertSeeText('Belum ada agenda mendatang.');
        $ids = [];
        for ($i = 1; $i <= 11; $i++) {
            $ids[] = $this->item('kegiatan-'.$i, '2026-12-02')->id;
        }
        $page = $this->get($index)->assertOk()->viewData('daftar');
        self::assertInstanceOf(LengthAwarePaginator::class, $page);
        self::assertSame(11, $page->total());
        self::assertSame(array_slice($ids, 0, 10), $page->getCollection()->modelKeys());
        $next = $this->get($page->nextPageUrl())->assertOk()->viewData('daftar');
        self::assertSame([$ids[10]], $next->getCollection()->modelKeys());
    }
}