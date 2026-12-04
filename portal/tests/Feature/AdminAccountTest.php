<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminAccountTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = bin2hex(random_bytes(6));
        $this->operator = new User(['name' => 'Operator uji akun', 'email' => "op-{$this->key}@example.test", 'password' => 'sandi-operator-uji']);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Guru Uji',
            'email' => "guru-{$this->key}@example.test",
            'password' => 'sandi-guru-uji-12',
            'password_confirmation' => 'sandi-guru-uji-12',
            'roles' => ['teacher'],
        ];
    }

    private function hasTeacherPermission(User $user): bool
    {
        return DB::table('user_permissions')->where('user_id', $user->id)->where('permission', 'manage-attendance')->exists();
    }

    public function test_only_operators_can_open_or_submit_the_account_pages(): void
    {
        $this->get(route('admin.akun.index'))->assertRedirectToRoute('admin.login');
        $this->post(route('admin.akun.store'), $this->payload())->assertRedirectToRoute('admin.login');

        $teacher = User::create(['name' => 'Guru lama', 'email' => "lama-{$this->key}@example.test", 'password' => 'sandi-guru-lama']);
        DB::table('user_permissions')->insert(['user_id' => $teacher->id, 'permission' => 'manage-attendance']);
        $this->actingAs($teacher, 'web');
        $this->get(route('admin.akun.index'))->assertForbidden();
        $this->post(route('admin.akun.store'), $this->payload(['roles' => ['operator']]))->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => "guru-{$this->key}@example.test"]);
    }

    public function test_operator_creates_a_teacher_account_that_can_log_in_to_the_teacher_portal(): void
    {
        $this->actingAs($this->operator, 'web')
            ->post(route('admin.akun.store'), $this->payload(['email' => "  Guru-{$this->key}@Example.TEST "]))
            ->assertRedirectToRoute('admin.akun.index')->assertSessionHas('success');

        $teacher = User::where('email', "guru-{$this->key}@example.test")->firstOrFail();
        self::assertFalse($teacher->is_operator);
        self::assertTrue($this->hasTeacherPermission($teacher));
        self::assertTrue(Hash::check('sandi-guru-uji-12', $teacher->password));

        $this->get(route('admin.akun.index'))->assertOk()->assertSeeText($teacher->email)->assertSeeText('Guru');

        Auth::guard('web')->logout();
        $this->post(route('teacher.login.store'), ['email' => $teacher->email, 'password' => 'sandi-guru-uji-12'])
            ->assertRedirectToRoute('teacher.dashboard');
        $this->assertAuthenticatedAs($teacher, 'web');
    }

    public function test_operator_creates_another_operator_that_can_log_in_to_the_panel(): void
    {
        $this->actingAs($this->operator, 'web')
            ->post(route('admin.akun.store'), $this->payload(['name' => 'Operator Baru', 'email' => "op2-{$this->key}@example.test", 'roles' => ['operator']]))
            ->assertRedirectToRoute('admin.akun.index');

        $created = User::where('email', "op2-{$this->key}@example.test")->firstOrFail();
        self::assertTrue($created->is_operator);
        self::assertFalse($this->hasTeacherPermission($created));

        Auth::guard('web')->logout();
        $this->post(route('admin.login.store'), ['email' => $created->email, 'password' => 'sandi-guru-uji-12'])
            ->assertRedirectToRoute('admin.publikasi.index');
        $this->assertAuthenticatedAs($created, 'web');
    }

    public function test_invalid_input_creates_nothing_and_never_returns_the_password(): void
    {
        $users = User::count();
        $this->actingAs($this->operator, 'web');

        $cases = [
            ['email' => strtoupper($this->operator->email)],
            ['password' => 'pendek', 'password_confirmation' => 'pendek'],
            ['password_confirmation' => 'sandi-lain-sekali'],
            ['password' => str_repeat(' ', 12), 'password_confirmation' => str_repeat(' ', 12)],
            ['roles' => []],
            ['roles' => ['admin']],
            ['name' => ''],
        ];
        foreach ($cases as $override) {
            $this->post(route('admin.akun.store'), $this->payload($override))
                ->assertRedirectToRoute('admin.akun.create')->assertSessionHasErrors()
                ->assertSessionMissing('_old_input.password');
        }

        $this->assertDatabaseCount('users', $users);
    }

    public function test_operator_resets_a_password_and_only_the_new_password_works(): void
    {
        $teacher = User::create(['name' => 'Guru lupa', 'email' => "lupa-{$this->key}@example.test", 'password' => 'sandi-lama-guru-12']);
        $teacher->setRememberToken('token-lama');
        $teacher->saveOrFail();

        $this->actingAs($this->operator, 'web');
        $this->get(route('admin.akun.password', $teacher->id))->assertOk()->assertSeeText($teacher->email);
        $this->patch(route('admin.akun.password.update', $teacher->id), ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertRedirectToRoute('admin.akun.password', $teacher->id)->assertSessionHasErrors('password');
        $this->patch(route('admin.akun.password.update', $teacher->id), ['password' => 'sandi-baru-guru-12', 'password_confirmation' => 'sandi-baru-guru-12'])
            ->assertRedirectToRoute('admin.akun.index')->assertSessionHas('success');

        $teacher->refresh();
        self::assertTrue(Hash::check('sandi-baru-guru-12', $teacher->password));
        self::assertFalse(Hash::check('sandi-lama-guru-12', $teacher->password));
        self::assertNotSame('token-lama', $teacher->getRememberToken());
        $this->get(route('admin.akun.index'))->assertOk();
    }

    public function test_reset_signs_out_existing_sessions_but_keeps_the_operator_resetting_their_own_password(): void
    {
        $this->actingAs($this->operator, 'web')->get(route('admin.publikasi.index'))->assertOk();

        $this->patch(route('admin.akun.password.update', $this->operator->id), ['password' => 'sandi-operator-baru', 'password_confirmation' => 'sandi-operator-baru'])
            ->assertRedirectToRoute('admin.akun.index');
        $this->get(route('admin.akun.index'))->assertOk();

        // Sesi yang menyimpan hash sandi lama harus dikeluarkan.
        $this->withSession(['password_hash_web' => Hash::make('hash-lama')])
            ->get(route('admin.publikasi.index'))->assertRedirectToRoute('admin.login');
        $this->assertGuest('web');
    }

    public function test_nonoperators_cannot_reset_passwords_and_the_help_page_is_linked_from_both_logins(): void
    {
        $teacher = User::create(['name' => 'Guru biasa', 'email' => "biasa-{$this->key}@example.test", 'password' => 'sandi-guru-biasa']);
        $before = $this->operator->password;
        $this->actingAs($teacher, 'web')
            ->patch(route('admin.akun.password.update', $this->operator->id), ['password' => 'sandi-penyusup-12', 'password_confirmation' => 'sandi-penyusup-12'])
            ->assertForbidden();
        self::assertSame($before, $this->operator->fresh()->password);

        Auth::guard('web')->logout();
        $this->get(route('admin.login'))->assertSee(route('password.help'));
        $this->get(route('teacher.login'))->assertSee(route('password.help'));
        $this->get(route('password.help'))->assertOk()->assertSeeText('Lupa kata sandi?')->assertSeeText('Atur ulang sandi');
    }
}
