<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Support\Env;
use RuntimeException;

abstract class TestCase extends LaravelTestCase
{
    public function createApplication(): Application
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';

        if (Env::get('APP_ENV') !== 'testing' || !is_file($app->basePath('.env.testing'))) {
            throw new RuntimeException('Tes dihentikan. Gunakan phpunit.xml dan siapkan portal/.env.testing sesuai tests/README.md.');
        }

        // Periksa konfigurasi efektif sebelum provider dan trait seperti RefreshDatabase dijalankan.
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            $config = $app['config'];
            $mysql = $config->get('database.connections.mysql', []);

            if ($app->configurationIsCached() || $app->environmentFile() !== '.env.testing' || !$app->environment('testing')) {
                throw new RuntimeException('Tes dihentikan. Laravel harus memuat .env.testing tanpa cache konfigurasi.');
            }

            if ($config->get('database.default') !== 'mysql'
                || ($mysql['driver'] ?? null) !== 'mysql'
                || ($mysql['host'] ?? null) !== '127.0.0.1' || (string) ($mysql['port'] ?? '') !== '3306'
                || ($mysql['database'] ?? null) !== 'sman9takalar_test' || ($mysql['username'] ?? null) !== 'sman9_test'
                || !empty($mysql['url']) || !empty($mysql['unix_socket']) || isset($mysql['read']) || isset($mysql['write'])) {
                throw new RuntimeException('Tes dihentikan. Gunakan sman9_test pada sman9takalar_test di 127.0.0.1:3306, tanpa URL, socket, atau koneksi alternatif.');
            }

            if ($config->get('session.driver') !== 'array' || $config->get('cache.default') !== 'array'
                || $config->get('queue.default') !== 'sync') {
                throw new RuntimeException('Tes dihentikan. Gunakan sesi/cache array dan antrean sync di .env.testing.');
            }
        });

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    // Login sungguhan memperbarui password_hash_* di sesi; actingAs tidak, jadi samakan agar auth.session tidak salah keluar.
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? $this->app['auth']->getDefaultDriver()));

        return parent::actingAs($user, $guard);
    }
}