<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicationStoreTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = new User([
            'name' => 'Operator uji tambah', 'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
        $this->actingAs($this->operator, 'web');
    }

    private function form(array $changes = []): array
    {
        return array_replace([
            'type' => 'announcement', 'status' => 'draft', 'title' => 'Jadwal layanan sekolah',
            'body' => "Pukul 09.00 WITA.\nBawa buku masing-masing.",
        ], $changes);
    }

    private function store(array $changes = []): TestResponse
    {
        return $this->post(route('admin.publikasi.store'), $this->form($changes));
    }

    public function test_create_draft_uses_session_author_and_ignores_server_owned_and_non_event_fields(): void
    {
        $this->store(['author_id' => 0, 'slug' => 'dari-form', 'published_at' => '2000-01-01',
            'event_date' => 'bukan-tanggal', 'location' => ['diabaikan']])
            ->assertRedirectToRoute('admin.publikasi.index')->assertSessionHas('success')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('publications', $this->form() + [
            'author_id' => $this->operator->id, 'slug' => 'jadwal-layanan-sekolah', 'published_at' => null,
            'event_date' => null, 'location' => null,
        ]);
        $this->get(route('admin.publikasi.index'))->assertOk()->assertSeeText('Jadwal layanan sekolah')->assertSeeText('Draf');
    }

    public function test_published_event_stores_the_server_time_valid_date_and_optional_location(): void
    {
        $this->freezeSecond();
        $input = ['type' => 'event', 'status' => 'published', 'event_date' => '2028-02-29', 'location' => str_repeat('é', 160)];
        $this->store($input + ['published_at' => '2000-01-01'])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHas('success');
        $this->assertDatabaseHas('publications', $this->form($input) + ['author_id' => $this->operator->id, 'published_at' => now()->toDateTimeString()]);

        $this->store(['type' => 'event', 'title' => 'Agenda tanpa lokasi', 'event_date' => '2028-02-29'])
            ->assertRedirectToRoute('admin.publikasi.index');
        $this->assertDatabaseHas('publications', ['title' => 'Agenda tanpa lokasi', 'location' => null, 'published_at' => null]);
    }

    public function test_slug_collisions_are_resolved_without_overwriting_or_crossing_types(): void
    {
        foreach (['announcement', 'announcement', 'news', 'announcement'] as $type) {
            $this->store(['type' => $type])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHas('success');
        }
        self::assertSame(['jadwal-layanan-sekolah', 'jadwal-layanan-sekolah-2', 'jadwal-layanan-sekolah-3'],
            $this->operator->publications()->where('type', 'announcement')->orderBy('id')->pluck('slug')->all());
        self::assertSame('jadwal-layanan-sekolah', $this->operator->publications()->where('type', 'news')->sole()->slug);
    }

    public function test_slugs_remain_usable_for_symbol_only_and_expanded_titles(): void
    {
        foreach (['!!!', str_repeat('@', 160), str_repeat('@', 160)] as $title) {
            $this->store(['title' => $title])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHasNoErrors();
        }
        $slugs = $this->operator->publications()->pluck('slug');
        self::assertCount(3, $slugs->unique());
        foreach ($slugs as $slug) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
            self::assertLessThanOrEqual(255, strlen($slug));
        }
    }

    public static function invalidForms(): array
    {
        return [
            'jenis dan status tidak terdaftar' => [['type' => 'lain', 'status' => 'arsip'], ['type', 'status']],
            'judul dan isi kosong' => [['title' => '   ', 'body' => '  '], ['title', 'body']],
            'judul terlalu panjang' => [['title' => str_repeat('a', 161)], ['title']],
            'tanggal agenda wajib' => [['type' => 'event'], ['event_date']],
            'hari tidak ada' => [['type' => 'event', 'event_date' => '2027-02-29'], ['event_date']],
            'tanggal bukan format form' => [['type' => 'event', 'event_date' => '31/12/2026'], ['event_date']],
            'tahun di luar DATE MySQL' => [['type' => 'event', 'event_date' => '0000-01-01'], ['event_date']],
            'lokasi terlalu panjang' => [['type' => 'event', 'event_date' => '2026-12-03', 'location' => str_repeat('é', 161)], ['location']],
        ];
    }

    #[DataProvider('invalidForms')]
    public function test_invalid_input_never_writes_a_publication(array $changes, array $fields): void
    {
        $count = Publication::count();
        $this->store($changes)->assertRedirectToRoute('admin.publikasi.create')->assertSessionHasErrors($fields)->assertSessionMissing('success');
        $this->assertDatabaseCount('publications', $count);
    }

    public function test_no_status_in_the_submitted_form_is_not_a_request_to_publish(): void
    {
        $input = $this->form();
        unset($input['status']);
        $this->postJson(route('admin.publikasi.store', ['status' => 'published']), $input)
            ->assertUnprocessable()->assertJsonValidationErrors(['status']);
        self::assertSame(0, $this->operator->publications()->count());
    }

    public function test_validation_redisplays_only_safe_scalar_input_and_indonesian_errors(): void
    {
        $input = ['type' => 'event', 'title' => ['bukan teks'], 'body' => 'Isi <contoh>', 'location' => 'Aula',
            'password' => 'rahasia-fiktif', 'author_id' => 0, '_token' => 'token-fiktif'];
        $this->post(route('admin.publikasi.store'), $input)->assertRedirectToRoute('admin.publikasi.create')
            ->assertSessionHasErrors(['title', 'status', 'event_date'])->assertSessionMissing('success');
        self::assertEquals(['type' => 'event', 'body' => 'Isi <contoh>', 'location' => 'Aula'], session()->getOldInput());
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('admin.publikasi.create'))->assertOk()
            ->assertSeeText('Tanggal kegiatan wajib diisi untuk agenda.')->assertSee('Isi &lt;contoh&gt;', false)
            ->assertSee('Aula')->assertDontSee('rahasia-fiktif');
        self::assertSame(0, $this->operator->publications()->count());
    }

    public function test_database_failure_has_no_success_flash_or_partial_row(): void
    {
        // Paksa kesalahan FK dalam transaksi tes tanpa mengubah skema atau mengganggu koneksi lain.
        Event::listen('eloquent.creating: '.Publication::class, static function (Publication $item): void {
            $item->author_id = 0;
        });
        $count = Publication::count();
        $this->store()->assertRedirectToRoute('admin.publikasi.create')->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertDatabaseCount('publications', $count);
    }
}