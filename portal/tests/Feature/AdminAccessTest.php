<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class AdminAccessTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;
    private Publication $draft;
    private string $password;
    private int $users;
    private int $publications;

    protected function setUp(): void
    {
        parent::setUp();

        $key = bin2hex(random_bytes(8));
        $this->password = bin2hex(random_bytes(24));
        $this->operator = new User([
            'name' => 'Operator uji akses', 'email' => "akses-{$key}@example.test", 'password' => $this->password,
        ]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();

        $this->draft = new Publication(['title' => "Draf uji {$key}", 'body' => "Isi privat {$key}."]);
        $this->draft->type = Publication::TYPE_ANNOUNCEMENT;
        $this->draft->slug = 'uji-akses-'.$key;
        $this->draft->author()->associate($this->operator);
        $this->draft->saveOrFail();
        $this->draft->refresh();
        $this->users = User::count();
        $this->publications = Publication::count();
    }

    private function assertRecordsIntact(): void
    {
        $this->assertDatabaseCount('users', $this->users);
        $this->assertDatabaseHas('users', [
            'id' => $this->operator->id, 'email' => $this->operator->email, 'is_operator' => $this->operator->is_operator,
        ]);
        $this->assertDatabaseCount('publications', $this->publications);
        self::assertSame($this->draft->getRawOriginal(), $this->draft->fresh()?->getRawOriginal());
    }

    private function continueSession(TestResponse $response): void
    {
        // Pakai cookie dari respons; permintaan berikutnya tidak mewarisi user yang diingat guard PHPUnit.
        $name = config('session.cookie');
        $cookie = $response->getCookie($name);
        self::assertNotNull($cookie);
        Auth::forgetGuards();
        $this->withCookie($name, $cookie->getValue());
    }

    private function login(?string $password = null): TestResponse
    {
        return $this->post(route('admin.login.store'), [
            'email' => $this->operator->email, 'password' => $password ?? $this->password,
        ]);
    }

    public function test_guest_can_read_the_school_profile_but_cannot_read_or_write_the_panel(): void
    {
        $this->get(route('public.profil'))->assertOk()->assertSeeText('Profil sekolah')
            ->assertDontSeeText($this->draft->body);
        $this->assertGuest('web');
        $this->assertRecordsIntact();

        $this->get(route('admin.publikasi.index'))->assertRedirectToRoute('admin.login')
            ->assertDontSeeText($this->draft->body);
        $this->post(route('admin.publikasi.store'), [
            'type' => 'announcement', 'title' => 'Pengumuman uji', 'body' => 'Isi uji.', 'status' => 'draft',
        ])->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
        $this->assertRecordsIntact();
    }

    public function test_operator_can_enter_and_logout_closes_read_and_write_access(): void
    {
        $this->continueSession($this->get(route('admin.login'))->assertOk());
        $login = $this->login()->assertRedirectToRoute('admin.publikasi.index')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->operator, 'web');
        $this->continueSession($login);

        $panel = $this->get(route('admin.publikasi.index'))->assertOk()->assertViewIs('admin.publications.index')
            ->assertSeeText($this->draft->title)->assertSeeText($this->operator->email)->assertSeeText('Keluar');
        $this->assertAuthenticatedAs($this->operator, 'web');
        $this->assertRecordsIntact();
        $this->continueSession($panel);

        $logout = $this->post(route('admin.logout'))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
        $this->continueSession($logout);
        $this->get(route('admin.publikasi.index'))->assertRedirectToRoute('admin.login');
        $this->delete(route('admin.publikasi.destroy', $this->draft->id))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
        $this->assertRecordsIntact();
    }

    public function test_nonoperator_cannot_read_or_publish_in_an_existing_session_or_log_in_again(): void
    {
        $login = $this->login()->assertRedirectToRoute('admin.publikasi.index');
        $this->operator->is_operator = false;
        $this->operator->saveOrFail();
        $this->continueSession($login);

        $this->get(route('admin.publikasi.index'))->assertForbidden()->assertDontSeeText($this->draft->body);
        $this->patch(route('admin.publikasi.publish', $this->draft->id))->assertForbidden();
        $this->assertAuthenticatedAs($this->operator, 'web');
        $this->assertRecordsIntact();

        $this->continueSession($this->post(route('admin.logout'))->assertRedirectToRoute('admin.login'));
        $this->login()->assertRedirectToRoute('admin.login')
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        $this->assertGuest('web');
        $this->assertRecordsIntact();
    }

    public function test_wrong_password_is_rejected_and_the_limit_temporarily_blocks_even_a_valid_login(): void
    {
        $this->freezeTime();
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->login('sandi-uji-salah')->assertRedirectToRoute('admin.login')
                ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        $this->assertGuest('web');
        $this->assertRecordsIntact();

        $this->login()->assertTooManyRequests()->assertHeader('Retry-After');
        $this->get(route('admin.publikasi.index'))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
        $this->assertRecordsIntact();

        $this->travel(61)->seconds();
        $this->login()->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($this->operator, 'web');
        $this->assertRecordsIntact();
    }
}