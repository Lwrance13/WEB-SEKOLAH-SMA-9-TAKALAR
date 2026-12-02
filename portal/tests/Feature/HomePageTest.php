<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

final class HomePageTest extends TestCase
{
    use DatabaseTransactions;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = User::create(['name' => 'Penulis uji Beranda', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
    }

    private function item(string $type, string $slug, ?string $publishedAt = '2026-11-30 09:00:00', ?string $eventDate = null): Publication
    {
        $item = $this->author->publications()->make(['title' => "Judul $type $slug", 'body' => "Isi $type $slug.", 'event_date' => $eventDate]);
        $item->type = $type;
        $item->slug = $slug;
        $item->status = $publishedAt === null ? 'draft' : 'published';
        $item->published_at = $publishedAt;
        $item->saveOrFail();

        return $item;
    }

    public function test_guest_sees_the_real_home_page_with_three_empty_collections(): void
    {
        $home = $this->get(route('public.home'))->assertOk()->assertViewIs('public.home')
            ->assertSeeText('Belum ada pengumuman.')->assertSeeText('Belum ada berita.')->assertSeeText('Belum ada agenda mendatang.')
            ->assertDontSeeText('Pratinjau Blade dengan data demo');
        foreach (['pengumumanTerbaru', 'beritaTerbaru', 'agendaTerdekat'] as $name) {
            $home->assertViewHas($name, fn ($items) => $items instanceof Collection && $items->isEmpty());
        }
        $this->assertGuest('web');
    }

    public function test_announcements_and_news_are_limited_independently_and_sorted_by_time_then_id(): void
    {
        $expected = [];
        $hidden = [];
        foreach (['pengumumanTerbaru' => 'announcement', 'beritaTerbaru' => 'news'] as $name => $type) {
            $latest = $this->item($type, 'terbaru', '2026-12-01 10:00:00');
            $a = $this->item($type, 'seri-a');
            $b = $this->item($type, 'seri-b');
            $hidden[] = $this->item($type, 'terlama', '2026-11-01 09:00:00');
            $hidden[] = $this->item($type, 'draf', null);
            $expected[$name] = [$latest, $b, $a];
        }

        $home = $this->get(route('public.home'))->assertOk();
        foreach ($expected as $name => $items) {
            self::assertSame(array_column($items, 'id'), $home->viewData($name)->modelKeys());
            $home->assertSeeInOrder(array_column($items, 'title'));
        }
        foreach ($hidden as $item) {
            $home->assertDontSee($item->title)->assertDontSee($item->body);
        }
    }

    public function test_agenda_uses_the_makassar_day_and_orders_same_day_events_by_ascending_id(): void
    {
        // Di UTC tanggal tetap 1 Desember sepanjang uji; di Makassar tanggal berubah setelah satu detik.
        $this->travelTo(Carbon::parse('2026-12-01 15:59:59', 'UTC'));
        $past = $this->item('event', 'lampau', eventDate: '2026-11-30');
        $lastToday = $this->item('event', 'hari-pertama', eventDate: '2026-12-01');
        $later = $this->item('event', 'lusa', eventDate: '2026-12-03');
        $a = $this->item('event', 'hari-kedua-a', eventDate: '2026-12-02');
        $b = $this->item('event', 'hari-kedua-b', eventDate: '2026-12-02');
        $draft = $this->item('event', 'draf', null, '2026-12-02');
        $undated = $this->item('event', 'tanpa-tanggal');

        $home = $this->get(route('public.home'))->assertOk()->assertDontSee($later->title);
        self::assertSame([$lastToday->id, $a->id, $b->id], $home->viewData('agendaTerdekat')->modelKeys());
        $this->travelTo(Carbon::parse('2026-12-01 16:00:00', 'UTC'));
        $home = $this->get(route('public.home'))->assertOk()->assertSeeInOrder([$a->title, $b->title, $later->title]);
        self::assertSame([$a->id, $b->id, $later->id], $home->viewData('agendaTerdekat')->modelKeys());
        foreach ([$past, $lastToday, $draft, $undated] as $hidden) {
            $home->assertDontSee($hidden->title);
        }
    }

    public function test_guest_home_and_list_reflect_publication_and_withdrawal_on_the_next_request(): void
    {
        $notice = $this->item('announcement', 'layanan-perpustakaan', null);
        $pages = [route('public.home'), route('public.pengumuman')];
        $link = route('public.pengumuman.show', $notice->slug);
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee($notice->title)->assertDontSee($link);
        }

        $notice->status = 'published';
        $notice->published_at = now();
        $notice->saveOrFail();
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSeeText($notice->title)->assertSee($link);
        }

        $notice->status = 'draft';
        $notice->published_at = null;
        $notice->saveOrFail();
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee($notice->title)->assertDontSee($notice->body)->assertDontSee($link);
        }
        $this->assertGuest('web');
    }
}