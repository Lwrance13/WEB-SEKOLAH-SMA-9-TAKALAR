<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateDemoAccounts extends Command
{
    protected $signature = 'demo:accounts';
    protected $description = 'Buat sepasang akun latihan lokal dengan sandi acak yang ditampilkan sekali.';

    public function handle(): int
    {
        $c = config('database.connections.mysql');
        if (!app()->environment('local', 'demo') || config('database.default') !== 'mysql'
            || !in_array($c['host'], ['127.0.0.1', 'localhost'], true) || !empty($c['url'])
            || !empty($c['unix_socket']) || isset($c['read']) || isset($c['write'])) {
            $this->error('Gunakan hanya pada database demo lokal.');
            return self::FAILURE;
        }

        $accounts = ['operator@example.test' => 'Operator Demo', 'guru@example.test' => 'Guru Demo'];
        $passwords = DB::transaction(static function () use ($accounts): array {
            if (User::whereIn('email', array_keys($accounts))->exists()) {
                return []; // Jangan mereset sandi atau mengubah izin akun lama.
            }
            $result = [];
            foreach ($accounts as $email => $name) {
                $result[$email] = Str::random(20);
                $user = new User(['name' => $name, 'email' => $email, 'password' => $result[$email]]);
                $user->is_operator = $email === 'operator@example.test';
                $user->saveOrFail();
                if (!$user->is_operator) {
                    DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-attendance', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            return $result;
        });
        if (!$passwords) {
            $this->warn('Email demo sudah digunakan. Tidak ada akun, sandi, atau izin yang diubah.');
            return self::FAILURE;
        }
        foreach ($passwords as $email => $password) {
            $this->line("$email : $password");
        }
        return self::SUCCESS;
    }
}