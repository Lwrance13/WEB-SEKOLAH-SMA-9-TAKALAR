<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicationSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private function draft(): array
    {
        $author = User::create([
            'name' => 'Penulis Uji',
            'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ]);

        return [
            'author_id' => $author->getKey(),
            'type' => 'announcement',
            'title' => 'Pengumuman uji',
            'slug' => 'uji-'.bin2hex(random_bytes(8)),
            'body' => 'Teks publikasi untuk tes skema.',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function test_draft_can_be_stored_without_a_publication_time_or_event_fields(): void
    {
        $draft = $this->draft();
        $id = DB::table('publications')->insertGetId($draft);

        $this->assertDatabaseHas('publications', [
            'id' => $id,
            'author_id' => $draft['author_id'],
            'status' => 'draft',
            'published_at' => null,
            'event_date' => null,
            'location' => null,
        ]);
    }

    public function test_different_types_can_share_a_slug_but_a_duplicate_pair_is_rejected(): void
    {
        $draft = $this->draft();
        DB::table('publications')->insert($draft);
        DB::table('publications')->insert(array_replace($draft, ['type' => 'news']));
        $event = array_replace($draft, [
            'type' => 'event', 'status' => 'published', 'published_at' => '2026-12-02 09:00:00',
            'event_date' => '2026-12-03', 'location' => 'Aula uji',
        ]);
        DB::table('publications')->insert($event);
        self::assertSame(3, DB::table('publications')->where('slug', $draft['slug'])->count());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('publications')->insert($draft);
    }

    public function test_a_publication_requires_an_existing_author(): void
    {
        $draft = $this->draft();
        User::destroy($draft['author_id']);

        try {
            DB::table('publications')->insert($draft);
            self::fail('MySQL menerima publikasi dengan penulis yang tidak ada.');
        } catch (QueryException $error) {
            self::assertSame(1452, $error->errorInfo[1]); // MySQL: parent row missing.
        }
    }

    public function test_deleting_a_referenced_author_does_not_remove_their_publications(): void
    {
        $draft = $this->draft();
        DB::table('publications')->insert($draft);

        try {
            User::destroy($draft['author_id']);
            self::fail('MySQL menghapus penulis yang masih dirujuk publikasi.');
        } catch (QueryException $error) {
            self::assertSame(1451, $error->errorInfo[1]); // MySQL: parent row referenced.
        }
        $this->assertDatabaseHas('publications', ['author_id' => $draft['author_id'], 'slug' => $draft['slug']]);
    }

    public static function invalidValues(): array
    {
        return [['type', 'article'], ['status', 'archived']];
    }

    #[DataProvider('invalidValues')]
    public function test_mysql_rejects_unknown_types_and_statuses(string $column, string $value): void
    {
        $draft = $this->draft();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($column);
        DB::table('publications')->insert(array_replace($draft, [$column => $value]));
    }
}