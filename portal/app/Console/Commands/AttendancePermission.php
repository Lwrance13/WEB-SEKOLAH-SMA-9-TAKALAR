<?php

namespace App\Console\Commands;

use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AttendancePermission extends Command
{
    protected $signature = 'attendance:permission {action : grant atau revoke} {user_id : ID satu akun pribadi}';

    protected $description = 'Beri atau cabut manage-attendance secara eksplisit untuk satu akun terverifikasi.';

    public function handle(): int
    {
        $action = $this->argument('action');
        $id = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! in_array($action, ['grant', 'revoke'], true) || $id === false || ! $this->input->isInteractive() || $this->option('no-interaction')) {
            $this->error('Gunakan grant/revoke, satu ID positif, dan terminal interaktif.');

            return self::FAILURE;
        }
        $email = Str::lower(trim((string) $this->ask('Email akun yang disetujui')));
        try {
            DB::transaction(function () use ($id, $email, $action): void {
                $user = DB::table('users')->where('id', $id)->lockForUpdate()->first();
                if (! $user || Str::lower($user->email) !== $email) {
                    throw new DomainException('ID dan email tidak cocok. Izin tidak diubah.');
                }
                $key = ['user_id' => $id, 'permission' => 'manage-attendance'];
                $permission = DB::table('user_permissions')->where($key);
                if ($action === 'revoke') {
                    $permission->delete();
                } elseif (! $permission->exists()) {
                    DB::table('user_permissions')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Gagal memproses izin. Periksa database dan status migration.');

            return self::FAILURE;
        }
        $this->info('Status manage-attendance untuk ID '.$id.': '.($action === 'grant' ? 'diberikan.' : 'dicabut.'));

        return self::SUCCESS;
    }
}