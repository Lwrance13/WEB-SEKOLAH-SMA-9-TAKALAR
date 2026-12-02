<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicPublicationTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = new User(['name' => 'Operator uji publik', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
        // Membuat penulis tidak membuat sesi login untuk pembaca.
    }

    private function publication(string $slug, string $type = 'announcement', bool $published = true): Publication
    {
        $item = $this->operator->publications()->make(['title' => "Judul {$type}: {$slug}", 'body' => "Isi {$type}: {$slug}."]);
        $item->type = $type;
        $item->slug = $slug;
        $item->event_date = $type === 'event' ? now('Asia/Makassar')->toDateString() : null;
        $item->status = $published ? 'published' : 'draft';
        $item->published_at = $published ? now() : null;
        $item->saveOrFail();

        return $item;
    }

    private function assertSchool404(string $url, Publication ...$hidden): void
    {
        $response = $this->get($url)->assertNotFound()
            ->assertSeeText('Halaman tidak ditemukan')
            ->assertSeeText('Halaman tidak tersedia atau kontennya belum dipublikasikan.')
            ->assertSee(route('public.pengumuman'));
        foreach ($hidden as $item) {
            $response->assertDontSee($item->title)->assertDontSee($item->body);
        }
        $this->assertGuest('web');
    }

    public function test_guest_reads_a_published_announcement_and_its_related_link_but_not_a_draft(): void
    {
        $active = $this->publication('jadwal-perpustakaan');
        $related = $this->publication('layanan-koperasi');
        $draft = $this->publication('rapat-internal', published: false);
        $draftUrl = route('public.pengumuman.show', $draft->slug);

        $this->get(route('public.pengumuman'))->assertOk()->assertSeeText($active->title)
            ->assertSee(route('public.pengumuman.show', $active->slug))->assertDontSee($draft->title)->assertDontSee($draftUrl);
        foreach ([[$active, $related], [$related, $active]] as [$article, $other]) {
            $this->get(route('public.pengumuman.show', $article->slug))->assertOk()
                ->assertSeeText($article->title)->assertSeeText($article->body)
                ->assertSeeText('Pengumuman lainnya')->assertSeeText($other->title)->assertSee(route('public.pengumuman.show', $other->slug))
                ->assertDontSee($draft->title)->assertDontSee($draft->body)->assertDontSee($draftUrl);
        }
        $this->assertSchool404($draftUrl, $draft);
    }

    public static function otherTypes(): array
    {
        return ['Berita' => ['news'], 'Agenda' => ['event']];
    }

    #[DataProvider('otherTypes')]
    public function test_wrong_type_is_404_even_if_a_draft_announcement_has_the_same_slug(string $type): void
    {
        $other = $this->publication('jadwal-bersama', $type);
        $url = route('public.pengumuman.show', $other->slug);
        $this->assertSchool404($url, $other);

        $draft = $this->publication($other->slug, published: false);
        $this->assertSchool404($url, $other, $draft);
    }

    public function test_a_previously_read_url_returns_404_after_delete_and_disappears_from_related_content(): void
    {
        $keep = $this->publication('layanan-tetap');
        $target = $this->publication('layanan-sementara');
        $news = $this->publication($target->slug, 'news');
        $url = route('public.pengumuman.show', $target->slug);
        $keepUrl = route('public.pengumuman.show', $keep->slug);

        $this->assertGuest('web');
        $this->get($url)->assertOk()->assertSeeText($target->title)->assertSeeText($target->body)->assertDontSee($news->body);
        $this->get($keepUrl)->assertOk()->assertSeeText($target->title)->assertSee($url);

        $this->actingAs($this->operator, 'web')->delete(route('admin.publikasi.destroy', $target->id))->assertRedirectToRoute('admin.publikasi.index');
        $this->assertDatabaseMissing('publications', ['id' => $target->id]);
        $this->assertDatabaseHas('publications', ['id' => $news->id, 'slug' => $target->slug, 'status' => 'published']);
        $this->post(route('admin.logout'))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');

        $this->assertSchool404($url, $target, $news);
        foreach ([route('public.home'), route('public.pengumuman'), $keepUrl] as $page) {
            $this->get($page)->assertOk()->assertSeeText($keep->title)
                ->assertDontSee($target->title)->assertDontSee($target->body)->assertDontSee($url);
        }
    }
}