<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminLoginTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $password, bool $operator): User
    {
        $user = new User([
            'name' => 'Pengguna uji login', 'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => $password,
        ]);
        $user->is_operator = $operator;
        $user->save();

        return $user;
    }

    public function test_operator_signs_in_with_a_new_session_and_can_use_it_on_the_next_request(): void
    {
        $password = ' '.bin2hex(random_bytes(20)).' ';
        $operator = $this->account($password, true);
        $this->get(route('admin.login'))->assertOk()->assertViewIs('admin.login');
        $oldId = session()->getId();
        $oldToken = session()->token();
        $cookie = config('session.cookie');

        $this->withCookie($cookie, $oldId)->post(route('admin.login.store'), [
            'email' => strtoupper($operator->email), 'password' => $password,
        ])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($operator, 'web');
        $newId = session()->getId();
        self::assertNotSame($oldId, $newId);
        self::assertNotSame($oldToken, session()->token());
        self::assertEmpty(session()->getHandler()->read($oldId));

        // Pakai cookie baru tanpa memakai kembali objek user yang di-cache guard.
        Auth::forgetGuards();
        $this->withCookie($cookie, $newId)->get(route('admin.login'))->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($operator, 'web');
    }

    public static function deniedAccounts(): array
    {
        return [['wrong-password'], ['unknown-email'], ['nonoperator']];
    }

    #[DataProvider('deniedAccounts')]
    public function test_rejected_logins_show_the_same_error_and_only_flash_the_email(string $case): void
    {
        $password = bin2hex(random_bytes(16));
        $user = $this->account($password, $case !== 'nonoperator');
        $email = $case === 'unknown-email' ? 'unknown-'.bin2hex(random_bytes(6)).'@example.test' : $user->email;
        $input = ['email' => $email, 'password' => $case === 'wrong-password' ? bin2hex(random_bytes(16)) : $password];
        $this->post(route('admin.login.store'), $input)
            ->assertRedirectToRoute('admin.login')
            ->assertSessionHasErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
            ->assertSessionHas('_old_input', ['email' => $email]);
        $this->assertGuest('web');

        $this->withCookie(config('session.cookie'), session()->getId())->get(route('admin.login'))
            ->assertOk()->assertSeeText('Email atau kata sandi tidak sesuai.')->assertDontSee($input['password']);
    }

    public function test_invalid_fields_do_not_authenticate_or_flash_the_password(): void
    {
        $this->post(route('admin.login.store'), ['email' => 'bukan-email', 'password' => ''])
            ->assertRedirectToRoute('admin.login')->assertSessionHasErrors(['email', 'password'])
            ->assertSessionHas('_old_input', ['email' => 'bukan-email']);
        $this->assertGuest('web');
    }

    public function test_invalid_field_types_do_not_break_the_form_or_echo_secrets_in_json(): void
    {
        $input = ['email' => [], 'password' => bin2hex(random_bytes(16))];
        $this->post(route('admin.login.store'), $input)->assertRedirectToRoute('admin.login')
            ->assertSessionHasErrors('email')->assertSessionHas('_old_input', []);
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('admin.login'))->assertOk();
        $this->postJson(route('admin.login.store'), $input)->assertUnprocessable()
            ->assertJsonValidationErrors('email')->assertDontSee($input['password']);
        $this->assertGuest('web');
    }

    public function test_seventh_attempt_is_limited_and_the_operator_can_retry_after_the_window(): void
    {
        $this->freezeTime();
        $password = bin2hex(random_bytes(16));
        $operator = $this->account($password, true);
        $credentials = ['email' => $operator->email, 'password' => $password];
        $url = route('admin.login.store');
        $wrong = array_replace($credentials, ['password' => bin2hex(random_bytes(16))]);
        for ($i = 0; $i < 6; $i++) {
            $this->post($url, $wrong)->assertRedirectToRoute('admin.login');
        }
        $this->post($url, $credentials)->assertStatus(429)->assertHeader('Retry-After')
            ->assertSeeText('Terlalu banyak percobaan masuk');
        $this->postJson($url, $credentials)->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('message', static fn (string $message) => str_contains($message, 'Terlalu banyak percobaan masuk'));
        $this->assertGuest('web');
        $this->travel(61)->seconds();
        $this->post($url, $credentials)->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($operator, 'web');
    }
}