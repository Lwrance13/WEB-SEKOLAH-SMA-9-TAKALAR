<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class UserModelTest extends TestCase
{
    use DatabaseTransactions;

    private function accountData(): array
    {
        return [
            'name' => 'Pengguna Uji',
            'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24)),
        ];
    }

    public function test_password_is_hashed_on_create_and_update_and_not_serialized(): void
    {
        $data = $this->accountData();
        $user = User::create($data)->refresh();

        $stored = DB::table('users')->where('id', $user->getKey())->value('password');
        self::assertNotSame($data['password'], $stored);
        self::assertTrue(Hash::check($data['password'], $stored));
        self::assertNotNull($user->created_at);
        self::assertNotNull($user->updated_at);
        self::assertArrayNotHasKey('password', $user->toArray());
        self::assertArrayNotHasKey('remember_token', $user->toArray());

        $newPassword = bin2hex(random_bytes(24));
        $user->update(['password' => $newPassword]);
        $stored = $user->refresh()->getAuthPassword();
        self::assertTrue(Hash::check($newPassword, $stored));
        self::assertFalse(Hash::check($data['password'], $stored));
    }

    public function test_mysql_rejects_a_second_user_with_the_same_email(): void
    {
        $data = $this->accountData();
        User::create($data);

        $this->expectException(UniqueConstraintViolationException::class);
        User::create($data);
    }

    public function test_only_an_explicitly_designated_operator_can_manage_publications(): void
    {
        $user = User::create($this->accountData())->refresh();
        self::assertFalse($user->is_operator);
        self::assertFalse($user->isFillable('is_operator'));
        self::assertFalse(Gate::forUser($user)->allows('manage-publications'));

        $user->is_operator = true;
        $user->save();
        self::assertTrue(Gate::forUser($user->refresh())->allows('manage-publications'));
        self::assertFalse(Gate::forUser($user)->allows('manage-attendance'));
    }
}