<?php

namespace Tests\Feature;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\TestCase;

final class DatabaseOutageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::get('/_uji/db/{code}', static function (string $code) {
            throw new QueryException('mysql', 'select 1', [], new PDOException("SQLSTATE[HY000] [$code] Pesan uji"));
        });
    }

    public function test_unreachable_database_shows_maintenance_page(): void
    {
        $this->get('/_uji/db/2002')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '300')
            ->assertSee('Situs sedang dalam pemeliharaan')
            ->assertDontSee('SQLSTATE');
    }

    public function test_json_request_gets_maintenance_message(): void
    {
        $this->getJson('/_uji/db/1203')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Layanan sedang dalam pemeliharaan. Coba lagi dalam beberapa menit.');
    }

    public function test_other_query_errors_remain_server_errors(): void
    {
        $this->get('/_uji/db/1146')->assertStatus(500)->assertDontSee('Situs sedang dalam pemeliharaan');
    }

    public function test_operator_session_during_outage_still_gets_public_and_maintenance_pages(): void
    {
        $provider = new class(app('hash'), \App\Models\User::class) extends EloquentUserProvider
        {
            public function retrieveById($identifier)
            {
                throw new QueryException('mysql', 'select * from users', [], new PDOException('SQLSTATE[HY000] [2002] Pesan uji'));
            }
        };
        Auth::guard('web')->setProvider($provider);
        $session = ['login_web_'.sha1(SessionGuard::class) => 1];

        $this->withSession($session)->get(route('public.profil'))->assertOk()->assertDontSee('Mode operator');
        $this->withSession($session)->get('/_uji/db/2002')->assertStatus(503)->assertSee('Situs sedang dalam pemeliharaan');
    }

    public function test_debug_mode_keeps_original_error(): void
    {
        config(['app.debug' => true]);

        $this->get('/_uji/db/2002')->assertStatus(500);
    }
}
