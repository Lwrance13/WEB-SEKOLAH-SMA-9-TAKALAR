<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicationUpdateTest extends TestCase
{
    use DatabaseTransactions;

    private User $author;
    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->author = $this->operator();
        $this->editor = $this->operator();
        $this->actingAs($this->editor, 'web');
    }

    private function operator(): User
    {
        $user = new User(['name' => 'Operator uji', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        $user->is_operator = true;
        $user->saveOrFail();

        return $user;
    }

    private function publication(string $type = 'announcement', bool $published = false): Publication
    {
        $item = new Publication(['title' => 'Judul awal', 'body' => 'Pukul 09.00 WITA.']);
        $item->author()->associate($this->author);
        $item->slug = 'uji-edit-'.bin2hex(random_bytes(8));
        $item->type = $type;
        if ($type === 'event') {
            $item->event_date = '2028-02-28';
            $item->location = 'Aula';
        }
        if ($published) {
            $item->status = 'published';
            $item->published_at = now()->subDay();
        }
        $item->saveOrFail();

        return $item->refresh();
    }

    public static function statuses(): array
    {
        return ['draf' => [false], 'terbit' => [true]];
    }

    #[DataProvider('statuses')]
    public function test_content_edit_preserves_identity_author_status_and_publication_time(bool $published): void
    {
        $item = $this->publication(published: $published);
        $other = $this->publication();
        $expected = $item->getRawOriginal();
        $input = ['title' => 'Judul baru', 'body' => 'Pukul 10.00 WITA.', 'id' => $other->id, 'slug' => 'slug-lain',
            'author_id' => $this->editor->id, 'type' => 'event', 'status' => $published ? 'draft' : 'published',
            'published_at' => '2000-01-01', 'event_date' => '2028-02-29', 'location' => 'Lapangan'];
        $this->travel(2)->minutes();
        $this->patch(route('admin.publikasi.update', $item->id), $input)->assertRedirectToRoute('admin.publikasi.edit', $item->id)
            ->assertSessionHas('success')->assertSessionHasNoErrors();
        self::assertSame(array_replace($expected, ['title' => $input['title'], 'body' => $input['body'], 'updated_at' => now()->toDateTimeString()]), $item->fresh()->getRawOriginal());
        $written = $item->fresh()->getRawOriginal();
        $this->travel(1)->minute();
        $this->patch(route('admin.publikasi.update', $item->id), $input)->assertRedirect();
        self::assertSame($written, $item->fresh()->getRawOriginal());
        self::assertSame($other->getRawOriginal(), $other->fresh()->getRawOriginal());
        self::assertSame(2, $this->author->publications()->count());
    }

    public function test_publish_withdraw_and_republish_are_separate_idempotent_transitions(): void
    {
        $item = $this->publication();
        $initial = $item->getRawOriginal();
        foreach (['publish', 'publish', 'unpublish', 'unpublish', 'publish'] as $action) {
            $previous = $item->getRawOriginal();
            $target = $action === 'publish' ? 'published' : 'draft';
            $this->travel(1)->minute();
            $this->patch(route('admin.publikasi.'.$action, $item->id), ['body' => 'Edit tidak tersimpan', 'published_at' => '2000-01-01', 'status' => 'lain'])
                ->assertRedirectToRoute('admin.publikasi.edit', $item->id)->assertSessionHas('success');
            $expected = $previous['status'] === $target ? $previous : array_replace($initial, [
                'status' => $target, 'published_at' => $target === 'published' ? now()->toDateTimeString() : null,
                'updated_at' => now()->toDateTimeString(),
            ]);
            self::assertSame($expected, $item->refresh()->getRawOriginal());
        }
        self::assertSame(1, $this->author->publications()->count());
    }

    public function test_event_edit_validates_the_stored_type_and_can_clear_its_location(): void
    {
        $item = $this->publication('event', true);
        $before = $item->getRawOriginal();
        $url = route('admin.publikasi.update', $item->id);
        $input = ['title' => 'Agenda baru', 'body' => 'Isi baru', 'type' => 'news', 'status' => 'draft'];
        $this->patch($url, $input + ['password' => 'rahasia-fiktif'])->assertRedirectToRoute('admin.publikasi.edit', $item->id)
            ->assertSessionHasErrors(['event_date' => 'Tanggal kegiatan wajib diisi untuk agenda.'])->assertSessionMissing('success');
        self::assertEquals(['title' => 'Agenda baru', 'body' => 'Isi baru'], session()->getOldInput());
        $this->patchJson($url, $input + ['event_date' => '2027-02-29', 'location' => str_repeat('a', 161)])
            ->assertUnprocessable()->assertJsonValidationErrors(['event_date', 'location']);
        self::assertSame($before, $item->fresh()->getRawOriginal());

        $this->patch($url, $input + ['event_date' => '2028-02-29', 'location' => ''])->assertRedirectToRoute('admin.publikasi.edit', $item->id)
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('publications', ['id' => $item->id, 'type' => 'event', 'status' => 'published', 'published_at' => $before['published_at'],
            'title' => 'Agenda baru', 'body' => 'Isi baru', 'event_date' => '2028-02-29', 'location' => null]);
    }

    public function test_invalid_text_leaves_the_row_unchanged(): void
    {
        $item = $this->publication();
        $url = route('admin.publikasi.update', $item->id);
        $this->patchJson($url, ['title' => str_repeat('a', 161), 'body' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['title', 'body']);
        $this->patchJson($url, ['title' => 'Judul', 'body' => ['bukan teks']])->assertUnprocessable()->assertJsonValidationErrors('body');
        self::assertSame($item->getRawOriginal(), $item->fresh()->getRawOriginal());
    }

    public function test_unknown_id_returns_404_for_each_action_even_with_an_empty_form(): void
    {
        $item = $this->publication();
        foreach (['update', 'publish', 'unpublish'] as $name) {
            $this->patch(route('admin.publikasi.'.$name, 0))->assertNotFound();
        }
        self::assertSame($item->getRawOriginal(), $item->fresh()->getRawOriginal());
        self::assertSame(1, $this->author->publications()->count());
    }

    public function test_failed_write_does_not_flash_success_or_change_stored_fields(): void
    {
        $item = $this->publication();
        Event::listen('eloquent.updating: '.Publication::class, static function (Publication $pending): void {
            $pending->author_id = 0; // Kegagalan FK di dalam transaksi tes saja.
        });
        $this->patch(route('admin.publikasi.update', $item->id), ['title' => 'Tidak tersimpan', 'body' => 'Isian aman'])
            ->assertRedirectToRoute('admin.publikasi.edit', $item->id)->assertSessionHas('error')->assertSessionMissing('success');
        self::assertSame('Isian aman', session()->getOldInput('body'));
        $this->patchJson(route('admin.publikasi.publish', $item->id))->assertServiceUnavailable();
        self::assertSame($item->getRawOriginal(), $item->fresh()->getRawOriginal());
    }
}