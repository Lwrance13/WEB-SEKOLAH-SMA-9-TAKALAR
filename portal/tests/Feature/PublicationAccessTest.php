<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicationAccessTest extends TestCase
{
    use DatabaseTransactions;

    private function account(bool $operator, ?string $password = null): User
    {
        $user = new User([
            'name' => $operator ? 'Operator untuk uji panel' : 'Pengguna tanpa izin',
            'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => $password ?? bin2hex(random_bytes(24)),
        ]);
        $user->is_operator = $operator;
        $user->save();

        return $user;
    }

    private function publication(User $author, bool $published = false): Publication
    {
        $slug = 'uji-akses-'.bin2hex(random_bytes(8));
        $item = new Publication(['title' => 'Judul '.$slug, 'body' => 'Isi '.$slug]);
        $item->author()->associate($author);
        $item->type = Publication::TYPE_ANNOUNCEMENT;
        $item->slug = $slug;
        if ($published) {
            $item->status = Publication::STATUS_PUBLISHED;
            $item->published_at = now();
        }
        $item->save();

        return $item->refresh();
    }

    public static function deniedActors(): array
    {
        return ['tamu' => [false], 'akun tanpa izin publikasi' => [true]];
    }

    #[DataProvider('deniedActors')]
    public function test_every_publication_endpoint_denies_access_without_disclosing_or_changing_records(bool $signedIn): void
    {
        $author = $this->account(true);
        $draft = $this->publication($author);
        $live = $this->publication($author, published: true);
        $count = Publication::count();
        if ($signedIn) {
            $this->actingAs($this->account(false), 'web');
        }

        $form = ['type' => 'announcement', 'title' => 'Judul baru', 'body' => 'Isi baru.'];
        $cases = [
            'index' => ['GET', [], []],
            'create' => ['GET', [], []],
            'store' => ['POST', [], $form + ['status' => 'draft']],
            'edit' => ['GET', [$draft->id], []],
            'update' => ['PATCH', [$draft->id], $form],
            'publish' => ['PATCH', [$draft->id], []],
            'unpublish' => ['PATCH', [$live->id], []],
            'confirm-delete' => ['GET', [$draft->id], []],
            'destroy' => ['DELETE', [$draft->id], []],
        ];
        $routes = collect(Route::getRoutes()->getRoutes())->filter(static fn ($route) =>
            $route->uri() === 'admin/publikasi' || str_starts_with($route->uri(), 'admin/publikasi/')
        );
        self::assertEqualsCanonicalizing(array_map(static fn ($name) => 'admin.publikasi.'.$name, array_keys($cases)),
            $routes->map(static fn ($route) => $route->getName())->values()->all());

        foreach ($cases as $name => [$method, $parameters, $payload]) {
            $url = route('admin.publikasi.'.$name, $parameters);
            $html = $this->call($method, $url, $payload);
            $json = $this->json($method, $url, $payload);
            if ($signedIn) {
                $html->assertForbidden()->assertSeeText('Akses ditolak');
                $json->assertForbidden()->assertJsonPath('message', 'Akun ini tidak memiliki izin untuk mengelola publikasi.');
            } else {
                $html->assertRedirectToRoute('admin.login');
                $json->assertUnauthorized();
            }
            foreach ([$html, $json] as $response) {
                $response->assertDontSee($draft->body)->assertDontSee($draft->title)->assertDontSee($author->email);
            }
            self::assertSame($count, Publication::count(), $name);
            self::assertSame($draft->getRawOriginal(), $draft->fresh()?->getRawOriginal(), $name);
            self::assertSame($live->getRawOriginal(), $live->fresh()?->getRawOriginal(), $name);
        }
    }

    public function test_publication_pages_receive_the_signed_in_operator_even_when_someone_else_wrote_the_item(): void
    {
        $author = $this->account(true);
        $item = $this->publication($author);
        $operator = $this->account(true);
        $this->actingAs($operator, 'web');

        foreach (['index' => [], 'create' => [], 'edit' => [$item->id], 'confirm-delete' => [$item->id]] as $name => $args) {
            $this->get(route('admin.publikasi.'.$name, $args))
                ->assertViewHas('operator', static fn ($value) => $value instanceof User && $value->is($operator))
                ->assertSeeText($operator->email);
        }
    }

    public function test_revoking_the_permission_blocks_the_next_request_without_requiring_logout(): void
    {
        $password = bin2hex(random_bytes(24));
        $operator = $this->account(true, $password);
        $this->post(route('admin.login.store'), ['email' => $operator->email, 'password' => $password])
            ->assertRedirectToRoute('admin.publikasi.index');
        $sessionId = session()->getId();

        User::whereKey($operator->id)->update(['is_operator' => false]);
        Auth::forgetGuards(); // Permintaan berikutnya memuat akun lagi dari database.
        $this->withCookie(config('session.cookie'), $sessionId)->get(route('admin.publikasi.index'))
            ->assertForbidden()->assertDontSee($operator->email);
        $this->assertAuthenticatedAs($operator, 'web');
    }
}