<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class OperatorSetupTest extends TestCase
{
    use DatabaseTransactions;

    private function email(): string
    {
        return bin2hex(random_bytes(8)).'@example.test';
    }

    public function test_create_then_repeat_keeps_the_same_account_and_hash_without_seeding_content(): void
    {
        $email = $this->email();
        $password = bin2hex(random_bytes(24));
        $publications = Publication::count();

        $this->artisan('operator:create')
            ->expectsQuestion('Email operator', strtoupper($email))
            ->expectsQuestion('Nama operator', 'Operator Uji')
            ->expectsQuestion('Kata sandi', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)
            ->doesntExpectOutputToContain($password)->assertSuccessful();

        $operator = User::where('email', $email)->sole();
        self::assertSame($email, $operator->email);
        self::assertTrue($operator->is_operator);
        self::assertTrue(Hash::check($password, $operator->password));
        $original = $operator->getRawOriginal();

        $this->artisan('operator:create')->expectsQuestion('Email operator', $email)->assertSuccessful();
        self::assertSame($original, User::where('email', $email)->sole()->getRawOriginal());
        self::assertSame($publications, Publication::count());
    }

    public function test_existing_non_operator_is_not_promoted_or_modified(): void
    {
        $user = User::create(['name' => 'Guru Uji', 'email' => $this->email(), 'password' => bin2hex(random_bytes(24))])->refresh();
        $original = $user->getRawOriginal();
        $this->artisan('operator:create')->expectsQuestion('Email operator', $user->email)->assertFailed();
        self::assertSame($original, $user->refresh()->getRawOriginal());
    }

    public function test_invalid_email_and_blank_name_do_not_create_accounts(): void
    {
        $before = User::count();
        $this->artisan('operator:create')->expectsQuestion('Email operator', 'bukan-email')->assertFailed();
        $this->artisan('operator:create')->expectsQuestion('Email operator', $this->email())
            ->expectsQuestion('Nama operator', '  ')->assertFailed();
        self::assertSame($before, User::count());
    }

    public function test_invalid_password_or_confirmation_does_not_create_an_account(): void
    {
        $email = $this->email();
        $password = bin2hex(random_bytes(24));
        foreach (['pendek', str_repeat('é', 37)] as $invalid) {
            $this->artisan('operator:create')->expectsQuestion('Email operator', $email)
                ->expectsQuestion('Nama operator', 'Operator Uji')->expectsQuestion('Kata sandi', $invalid)
                ->assertFailed();
        }
        $this->artisan('operator:create')->expectsQuestion('Email operator', $email)
            ->expectsQuestion('Nama operator', 'Operator Uji')->expectsQuestion('Kata sandi', $password)
            ->expectsQuestion('Ulangi kata sandi', $password.'x')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }
}