<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class AdminPublicationPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = new User([
            'name' => 'Operator uji halaman', 'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
        $this->actingAs($this->operator, 'web');
    }

    private function item(string $type = 'announcement', string $status = 'draft'): Publication
    {
        $slug = 'uji-halaman-'.bin2hex(random_bytes(8));
        $item = new Publication(['title' => 'Judul '.$slug, 'body' => 'Isi '.$slug]);
        $item->author()->associate($this->operator);
        $item->slug = $slug;
        $item->type = $type;
        $item->status = $status;
        $item->published_at = $status === 'published' ? now() : null;
        $item->saveOrFail();

        return $item->refresh();
    }

    public function test_empty_database_shows_the_empty_list_without_demo_content(): void
    {
        $response = $this->get(route('admin.publikasi.index'))
            ->assertOk()->assertViewIs('admin.publications.index')->assertSeeText('Tidak ada konten')
            ->assertSeeText('0 konten')->assertViewHas('selectedType', '')->assertViewHas('selectedStatus', '')
            ->assertViewHas('daftar', fn ($list) => $list instanceof LengthAwarePaginator && $list->total() === 0);
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertDatabaseCount('publications', 0);
    }

    public function test_filters_work_independently_and_blank_values_show_all_records(): void
    {
        $draft = $this->item();
        $published = $this->item('announcement', 'published');
        $news = $this->item('news');
        foreach ([
            [['type' => 'announcement'], [$draft->id, $published->id]],
            [['status' => 'draft'], [$draft->id, $news->id]],
            [['type' => '', 'status' => ''], [$draft->id, $published->id, $news->id]],
        ] as [$query, $ids]) {
            $list = $this->get(route('admin.publikasi.index', $query))->assertOk()->viewData('daftar');
            self::assertEqualsCanonicalizing($ids, $list->getCollection()->modelKeys());
        }
    }

    public function test_second_page_preserves_both_filters_and_orders_ties_by_id(): void
    {
        $this->freezeTime();
        $ids = [];
        for ($i = 0; $i < 17; $i++) {
            $ids[] = $this->item()->id;
        }
        // Perubahan terbaru harus menang meskipun ID-nya paling kecil.
        Publication::whereKey($ids[0])->update(['updated_at' => now()->addMinute()]);
        $this->item('news', 'draft');
        $this->item('announcement', 'published');
        $expected = [$ids[0], ...array_reverse(array_slice($ids, 1))];

        $filters = ['type' => 'announcement', 'status' => 'draft', 'q' => 'uji-halaman'];
        $first = $this->get(route('admin.publikasi.index', $filters))->assertOk()
            ->assertViewHas('selectedType', 'announcement')->assertViewHas('selectedStatus', 'draft')
            ->assertSeeText('Halaman 1 dari 2');
        $page = $first->viewData('daftar');
        self::assertInstanceOf(LengthAwarePaginator::class, $page);
        self::assertSame(17, $page->total());
        self::assertSame(15, $page->perPage());
        self::assertSame(array_slice($expected, 0, 15), $page->getCollection()->modelKeys());
        $next = $page->nextPageUrl();
        $first->assertSee($next);
        parse_str(parse_url($next, PHP_URL_QUERY), $params);
        self::assertEquals($filters + ['page' => '2'], $params);

        $second = $this->get($next)->assertOk()->assertSeeText('Halaman 2 dari 2')->viewData('daftar');
        self::assertSame(array_slice($expected, 15), $second->getCollection()->modelKeys());
    }

    public function test_keyword_matches_title_or_body_and_respects_both_filters(): void
    {
        $byTitle = $this->item('news');
        $byTitle->update(['title' => 'Jadwal Ujian Sekolah']);
        $byBody = $this->item('news');
        $byBody->update(['body' => 'Ruang ujian sekolah berubah.']);
        $this->item('news');
        $this->item('event')->update(['body' => 'Ujian sekolah']);
        $this->item('news', 'published')->update(['body' => 'Ujian sekolah']);

        $response = $this->get(route('admin.publikasi.index', ['q' => '  ujian sekolah  ', 'type' => 'news', 'status' => 'draft']))
            ->assertOk()->assertSee('value="ujian sekolah"', false);
        self::assertEqualsCanonicalizing([$byTitle->id, $byBody->id], $response->viewData('daftar')->getCollection()->modelKeys());
    }

    public function test_keyword_is_literal_and_an_empty_query_restores_the_list(): void
    {
        $match = $this->item();
        $match->update(['title' => 'Target 50%_!']);
        $other = $this->item();
        $other->update(['title' => 'Target 5Xabc!']);
        foreach (['%_!', '0'] as $q) {
            // Gunakan judul dan isi deterministik agar kata kunci tidak kebetulan ada pada slug fixture.
            $other->update(['body' => 'Isi biasa']);
            $list = $this->get(route('admin.publikasi.index', ['q' => $q]))->assertOk()->viewData('daftar');
            self::assertSame([$match->id], $list->getCollection()->modelKeys());
        }
        $this->get(route('admin.publikasi.index', ['q' => '   ']))->assertOk()->assertSeeText('2 konten');
        $this->get(route('admin.publikasi.index', ['q' => 'tidak-ditemukan', 'status' => 'draft']))
            ->assertOk()->assertSeeText('Tidak ada hasil pencarian')->assertSeeText('Hapus kata kunci')
            ->assertSee(route('admin.publikasi.index', ['status' => 'draft']));
    }

    public function test_invalid_keyword_is_rejected(): void
    {
        foreach ([['x'], str_repeat('a', 101)] as $q) {
            $this->get(route('admin.publikasi.index', ['q' => $q]))->assertUnprocessable();
        }
    }

    public function test_create_form_defaults_to_announcement_and_accepts_each_supported_type(): void
    {
        $count = Publication::count();
        foreach ([null, 'announcement', 'news', 'event'] as $requested) {
            $type = $requested ?? 'announcement';
            $this->get(route('admin.publikasi.create', ['type' => $requested]))->assertOk()->assertViewIs('admin.publications.form')
                ->assertViewHas('selectedType', $type)->assertViewMissing('item')
                ->assertSee('value="'.$type.'" selected', false)->assertSee(route('admin.publikasi.store'));
        }
        $this->assertDatabaseCount('publications', $count);
    }

    public function test_edit_and_confirmation_read_the_requested_record_without_changing_it(): void
    {
        $other = $this->item();
        $item = $this->item('event', 'published');
        $this->get(route('admin.publikasi.edit', $item->id))->assertOk()->assertViewIs('admin.publications.form')
            ->assertViewHas('item', fn (Publication $found) => $found->is($item))->assertSee($item->body)
            ->assertSee(route('admin.publikasi.update', $item->id))->assertDontSee($other->body);
        $this->get(route('admin.publikasi.confirm-delete', $item->id))->assertOk()->assertViewIs('admin.publications.delete')
            ->assertViewHas('item', fn (Publication $found) => $found->is($item))->assertSeeText($item->title)
            ->assertSee(route('admin.publikasi.destroy', $item->id))->assertDontSeeText($other->title);
        self::assertSame($item->getRawOriginal(), $item->fresh()?->getRawOriginal());
        $this->assertDatabaseCount('publications', 2);
    }

    public function test_missing_items_are_404_and_invalid_filters_are_rejected(): void
    {
        foreach (['edit', 'confirm-delete'] as $name) {
            $this->get(route('admin.publikasi.'.$name, 0))->assertNotFound()->assertSeeText('Halaman tidak ditemukan');
        }
        foreach ([['type' => 'lain'], ['status' => 'lain'], ['type' => ['news']], ['status' => ['draft']]] as $query) {
            $this->get(route('admin.publikasi.index', $query))->assertUnprocessable();
        }
        $this->get(route('admin.publikasi.create', ['type' => 'lain']))->assertUnprocessable();
    }
}