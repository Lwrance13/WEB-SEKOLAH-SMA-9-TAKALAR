<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleInputException;
use Symfony\Component\Console\Question\Question;

final class AttendanceAccount extends Command
{
    protected $signature = 'attendance:account';

    protected $description = 'Buat satu akun pribadi baru tanpa izin publikasi atau absensi.';

    public function handle(): int
    {
        if (! $this->input->isInteractive() || $this->option('no-interaction')) {
            $this->error('Gunakan terminal interaktif untuk membuat akun.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->ask('Email akun pribadi')));
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }

        try {
            if (User::where('email', $email)->useWritePdo()->exists()) {
                $this->error('Akun sudah ada. Nama, sandi, dan izin tidak diubah.');

                return self::FAILURE;
            }
            $name = trim((string) $this->ask('Nama pemilik akun'));
            if ($name === '' || mb_strlen($name) > 255) {
                $this->error('Isi nama dalam 1–255 karakter.');

                return self::FAILURE;
            }
            $password = $this->hiddenPassword('Kata sandi');
            if (mb_strlen($password) < 12 || strlen($password) > 72 || trim($password) === '' || str_contains($password, "\0")) {
                $this->error('Gunakan sandi minimal 12 karakter, maksimal 72 byte, bukan spasi saja.');

                return self::FAILURE;
            }
            if ($password !== $this->hiddenPassword('Ulangi kata sandi')) {
                $this->error('Konfirmasi tidak cocok. Akun tidak dibuat.');

                return self::FAILURE;
            }
            // Hash secara eksplisit, termasuk bila masukan kebetulan menyerupai hash yang valid.
            $user = User::create(['name' => $name, 'email' => $email, 'password' => \Illuminate\Support\Facades\Hash::make($password)]);
        } catch (ConsoleInputException) {
            $this->error('Input tersembunyi tidak tersedia atau dibatalkan. Akun tidak dibuat.');

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Gagal membuat akun. Periksa koneksi, migration, dan kemungkinan email sudah dipakai.');

            return self::FAILURE;
        }
        $this->info("Akun pribadi ID {$user->id} dibuat tanpa izin. Tidak ada kelas yang ditugaskan.");

        return self::SUCCESS;
    }

    private function hiddenPassword(string $prompt): string
    {
        $question = (new Question($prompt))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return rtrim((string) $this->output->askQuestion($question), "\r\n");
    }
}