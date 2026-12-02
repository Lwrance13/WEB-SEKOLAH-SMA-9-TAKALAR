<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleInputException;
use Symfony\Component\Console\Question\Question;

class CreateOperator extends Command
{
    protected $signature = 'operator:create';

    protected $description = 'Buat akun operator publikasi tanpa mengubah akun yang sudah ada.';

    public function handle(): int
    {
        if (!$this->input->isInteractive() || $this->option('no-interaction')) {
            $this->error('Jalankan perintah ini di terminal interaktif.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->ask('Email operator')));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email operator tidak valid.');

            return self::FAILURE;
        }

        $existing = User::where('email', $email)->first();
        if ($existing !== null) {
            return $this->reportExisting($existing);
        }

        $name = trim((string) $this->ask('Nama operator'));
        if ($name === '' || mb_strlen($name) > 255) {
            $this->error('Nama operator wajib diisi, maksimal 255 karakter.');

            return self::FAILURE;
        }

        try {
            $password = $this->hiddenPassword('Kata sandi');
            if (mb_strlen($password) < 12 || strlen($password) > 72 || trim($password) === '' || str_contains($password, "\0")) {
                $this->error('Gunakan sandi minimal 12 karakter dan maksimal 72 byte, bukan spasi saja.');

                return self::FAILURE;
            }
            if ($password !== $this->hiddenPassword('Ulangi kata sandi')) {
                $this->error('Konfirmasi kata sandi tidak cocok. Akun tidak dibuat.');

                return self::FAILURE;
            }
        } catch (ConsoleInputException) {
            $this->error('Input sandi tersembunyi tidak tersedia atau dibatalkan. Akun tidak dibuat.');

            return self::FAILURE;
        }

        $operator = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
        $operator->is_operator = true;
        try {
            $operator->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            // Proses setup lain mungkin menyimpan email yang sama selama prompt berlangsung.
            $existing = User::where('email', $email)->useWritePdo()->first();
            if ($existing !== null) {
                return $this->reportExisting($existing);
            }
            $this->error('Akun tidak dibuat karena terjadi konflik data.');

            return self::FAILURE;
        }

        $this->info('Akun operator publikasi berhasil dibuat.');

        return self::SUCCESS;
    }

    private function hiddenPassword(string $prompt): string
    {
        $question = (new Question($prompt))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        // Buang pemisah baris terminal saja; spasi di dalam sandi tetap bermakna.
        return rtrim((string) $this->output->askQuestion($question), "\r\n");
    }

    private function reportExisting(User $user): int
    {
        if (!$user->is_operator) {
            $this->error('Email sudah dipakai akun nonoperator. Izin dan sandi tidak diubah.');

            return self::FAILURE;
        }

        $this->info('Akun operator sudah ada. Nama dan sandi tidak diubah.');

        return self::SUCCESS;
    }
}