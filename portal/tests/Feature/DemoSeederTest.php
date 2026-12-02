<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_default_seeder_does_not_create_content_or_accounts(): void
    {
        $before = [User::count(), Publication::count()];
        self::assertSame(0, Artisan::call('db:seed'));
        self::assertSame($before, [User::count(), Publication::count()]);
    }

    public static function deniedEnvironments(): array
    {
        return [['production', true], ['staging', true], ['local', false], ['demo', false]];
    }

    #[DataProvider('deniedEnvironments')]
    public function test_demo_seeder_requires_both_an_allowed_environment_and_explicit_opt_in(string $environment, bool $enabled): void
    {
        // Ubah penanda lingkungan setelah guard DB tes lulus; koneksi tidak diganti.
        $this->app->detectEnvironment(static fn () => $environment);
        config(['site.demo' => $enabled]);
        $before = [User::count(), Publication::count()];
        try {
            Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
            self::fail('Seeder demo seharusnya ditolak.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('SITE_DEMO=true', $error->getMessage());
        }
        self::assertSame($before, [User::count(), Publication::count()]);
    }

    public function test_demo_seed_only_adds_a_labelled_draft_and_leaves_existing_edits_intact(): void
    {
        $this->app->detectEnvironment(static fn () => 'local');
        config(['site.demo' => true]);
        $operator = new User(['name' => 'Operator Uji', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        $operator->is_operator = true;
        $operator->save();
        $before = User::count();

        $this->seed(DemoSeeder::class);
        $item = Publication::where('slug', 'demo-layanan-perpustakaan')->where('type', Publication::TYPE_ANNOUNCEMENT)->sole();
        self::assertStringStartsWith('[DEMO]', $item->title);
        self::assertTrue($item->author->is_operator);
        self::assertSame(Publication::STATUS_DRAFT, $item->status);
        self::assertNull($item->published_at);
        $item->update(['body' => 'Koreksi operator uji.']);
        $rows = Publication::count();
        $this->seed(DemoSeeder::class);
        self::assertSame('Koreksi operator uji.', $item->refresh()->body);
        self::assertSame($rows, Publication::count());
        self::assertSame($before, User::count());
    }
}