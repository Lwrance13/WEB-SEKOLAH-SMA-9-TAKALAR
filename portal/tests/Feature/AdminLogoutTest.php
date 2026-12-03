<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class AdminLogoutTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(): User
    {
        $password = bin2hex(random_bytes(24));
        $operator = new User([
            'name' => 'Operator uji keluar',
            'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => $password,
        ]);
        $operator->is_operator = true;
        $operator->save();

        $this->withSession(['panel_state' => 'test'])->post(route('admin.login.store'), [
            'email' => $operator->email, 'password' => $password,
        ])->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($operator, 'web');
        $this->withCookie(config('session.cookie'), session()->getId());

        return $operator;
    }

    public function test_logout_invalidates_the_authenticated_session_and_rotates_the_csrf_token(): void
    {
        $this->signIn();
        $oldId = session()->getId();
        $oldToken = session()->token();
        self::assertSame('test', session('panel_state'));
        self::assertNotEmpty(session()->getHandler()->read($oldId));

        $this->post(route('admin.logout'), ['_token' => $oldToken])
            ->assertRedirectToRoute('admin.login')->assertSessionMissing('panel_state');
        $this->assertGuest('web');
        $guestId = session()->getId();
        self::assertNotSame($oldId, $guestId);
        self::assertNotEmpty(session()->token());
        self::assertNotSame($oldToken, session()->token());
        self::assertEmpty(session()->getHandler()->read($oldId));

        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $guestId)->get(route('admin.publikasi.index'))
            ->assertRedirectToRoute('admin.login');
        $this->get(route('admin.login'))->assertOk()->assertViewIs('admin.login');
    }

    public function test_get_logout_does_not_end_the_session(): void
    {
        $operator = $this->signIn();
        $this->get(route('admin.logout'))->assertStatus(405);
        Auth::forgetGuards();
        $this->get(route('admin.login'))->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($operator, 'web');
    }

    public function test_an_authenticated_user_can_still_sign_out_after_losing_publication_permission(): void
    {
        $operator = $this->signIn();
        $operator->is_operator = false;
        $operator->save();
        Auth::forgetGuards();
        $this->get(route('admin.publikasi.index'))->assertForbidden();
        $this->post(route('admin.logout'))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
    }

    public function test_logout_requires_a_web_session(): void
    {
        $this->post(route('admin.logout'))->assertRedirectToRoute('admin.login');
        $this->postJson(route('admin.logout'))->assertUnauthorized();
        $this->assertGuest('web');
    }
}