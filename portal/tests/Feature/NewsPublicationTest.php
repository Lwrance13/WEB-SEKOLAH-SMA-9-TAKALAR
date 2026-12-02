<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class NewsPublicationTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->operator = new User(['name' => 'Operator uji Berita', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
    }

    private function item(string $slug, string $type = 'news', ?string $at = '2026-12-01 09:00:00'): Publication
    {
        $item = $this->operator->publications()->make(['title' => "Judul $type: $slug", 'body' => "Isi $type: $slug."]);
        $item->type = $type;
        $item->slug = $slug;
        $item->status = $at === null ? 'draft' : 'published';
        $item->published_at = $at;
        $item->saveOrFail();

        return $item;
    }

    public function test_guest_news_list_filters_before_paginating_and_orders_publication_time_then_id(): void
    {
        $draft = $this->item('belum-terbit', at: null);
        $notice = $this->item('bukan-berita', 'announcement');
        $index = route('public.berita');
        $this->get($index)->assertOk()->assertViewIs('public.publications.index')->assertViewHas('type', 'news')
            ->assertSeeText('Belum ada berita.')->assertDontSee($draft->title)->assertDontSee($notice->title);

        $first = $this->item('paling-baru', at: '2026-12-02 09:00:00');
        $tied = [];
        for ($i = 1; $i <= 10; $i++) {
            $tied[] = $this->item('seri-'.$i)->id;
        }
        $last = $this->item('terlama', at: '2026-11-30 09:00:00');
        $expected = [$first->id, ...array_reverse($tied), $last->id];
        $response = $this->get($index)->assertOk()->assertSeeText($first->title)->assertSee(route('public.berita.show', $first->slug))
            ->assertDontSee($draft->title)->assertDontSee($notice->title);
        $page = $response->viewData('daftar');
        self::assertInstanceOf(LengthAwarePaginator::class, $page);
        self::assertSame(12, $page->total());
        self::assertSame(array_slice($expected, 0, 10), $page->getCollection()->modelKeys());
        $response->assertSee($page->nextPageUrl());
        $second = $this->get($page->nextPageUrl())->assertOk()->assertSeeText($last->title)->assertDontSee($draft->body)->assertDontSee($notice->title);
        self::assertSame(array_slice($expected, 10), $second->viewData('daftar')->getCollection()->modelKeys());
        $this->assertGuest('web');
    }

    public function test_detail_and_its_three_related_links_contain_only_published_news(): void
    {
        $active = $this->item('liputan');
        $active->update(['body' => 'Isi <b>berita</b> sebagai teks.']);
        $notice = $this->item('liputan', 'announcement');
        $draft = $this->item('internal', at: null);
        $event = $this->item('jadwal-lain', 'event');
        $older = $this->item('lama', at: '2026-11-01 09:00:00');
        $newest = $this->item('baru', at: '2026-12-02 09:00:00');
        $a = $this->item('terkait-a');
        $b = $this->item('terkait-b');
        $detail = $this->get(route('public.berita.show', $active->slug))->assertOk()->assertViewIs('public.publications.show')
            ->assertSeeText($active->title)->assertSee($active->body)->assertDontSee('<b>berita</b>', false)
            ->assertSeeText('Berita lainnya')->assertSeeInOrder([$newest->title, $b->title, $a->title])
            ->assertSee(route('public.berita.show', $newest->slug))->assertDontSee($notice->body)->assertDontSee($older->title)
            ->assertDontSee($draft->title)->assertDontSee($event->title);
        self::assertSame([$newest->id, $b->id, $a->id], $detail->viewData('lainnya')->modelKeys());
        foreach ([$draft, $event] as $hidden) {
            $this->get(route('public.berita.show', $hidden->slug))->assertNotFound()->assertSeeText('Halaman tidak ditemukan')
                ->assertDontSee($hidden->title)->assertDontSee($hidden->body);
        }
    }

    public function test_admin_news_lifecycle_never_substitutes_an_announcement_with_the_same_slug(): void
    {
        $form = ['title' => 'Festival literasi', 'body' => 'Informasi pendaftaran pengunjung.'];
        $this->actingAs($this->operator, 'web')->post(route('admin.publikasi.store'), $form + ['type' => 'announcement', 'status' => 'published'])
            ->assertRedirectToRoute('admin.publikasi.index');
        $this->post(route('admin.publikasi.store'), array_replace($form, ['type' => 'news', 'status' => 'draft', 'body' => 'Liputan kegiatan siswa.']))
            ->assertRedirectToRoute('admin.publikasi.index');
        $notice = $this->operator->publications()->where('type', 'announcement')->sole();
        $news = $this->operator->publications()->where('type', 'news')->sole();
        self::assertSame($notice->slug, $news->slug);
        self::assertNotSame($notice->id, $news->id);
        $newsUrl = route('public.berita.show', $news->slug);
        $noticeUrl = route('public.pengumuman.show', $notice->slug);
        $checkPair = function (?string $body) use ($newsUrl, $noticeUrl, $notice): void {
            Auth::forgetGuards(); // Mulai permintaan sebagai tamu, tanpa pengguna dari actingAs().
            $this->assertGuest('web');
            $this->get($noticeUrl)->assertOk()->assertSeeText($notice->body)->assertDontSee('Liputan kegiatan siswa.')->assertDontSee('Liputan diperbarui.');
            $list = $this->get(route('public.berita'))->assertOk();
            $detail = $this->get($newsUrl)->assertDontSee($notice->body);
            if ($body === null) {
                $list->assertDontSee($newsUrl);
                $detail->assertNotFound()->assertSeeText('Halaman tidak ditemukan');
            } else {
                $list->assertSee($newsUrl);
                $detail->assertOk()->assertSeeText($body);
            }
        };
        $checkPair(null);
        $this->actingAs($this->operator, 'web')->patch(route('admin.publikasi.publish', $news->id))->assertRedirectToRoute('admin.publikasi.edit', $news->id);
        $checkPair('Liputan kegiatan siswa.');
        $publishedAt = $news->fresh()->getRawOriginal('published_at');
        $this->travel(1)->minute();
        $this->actingAs($this->operator, 'web')->patch(route('admin.publikasi.update', $news->id), ['title' => 'Festival selesai', 'body' => 'Liputan diperbarui.'])
            ->assertRedirectToRoute('admin.publikasi.edit', $news->id);
        $checkPair('Liputan diperbarui.');
        $this->assertDatabaseHas('publications', ['id' => $news->id, 'slug' => $news->slug, 'published_at' => $publishedAt, 'status' => 'published']);
        $this->actingAs($this->operator, 'web')->patch(route('admin.publikasi.unpublish', $news->id))->assertRedirectToRoute('admin.publikasi.edit', $news->id);
        $checkPair(null);
        $this->actingAs($this->operator, 'web')->delete(route('admin.publikasi.destroy', $news->id))->assertRedirectToRoute('admin.publikasi.index');
        $checkPair(null);
        $this->assertDatabaseMissing('publications', ['id' => $news->id]);
        self::assertSame($notice->getRawOriginal(), $notice->fresh()->getRawOriginal());
    }
}