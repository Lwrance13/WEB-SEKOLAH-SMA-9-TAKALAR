<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AttendanceSetupTest extends TestCase
{
    use DatabaseTransactions;

    private array $tempFiles = [];

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'setup-test-');
        self::assertNotFalse($path);
        $this->tempFiles[] = $path;
        self::assertSame(strlen($content), file_put_contents($path, $content));

        return $path;
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->tempFiles as $path) {
                unlink($path);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function key(): string
    {
        return 'T'.strtoupper(bin2hex(random_bytes(6)));
    }

    private function account(): User
    {
        return User::create(['name' => 'Pengguna Uji', 'email' => strtolower($this->key()).'@example.test', 'password' => bin2hex(random_bytes(16))]);
    }

    public function test_account_is_personal_and_has_no_implicit_access_or_reset(): void
    {
        $email = strtolower($this->key()).'@example.test';
        $password = bin2hex(random_bytes(20));
        $this->artisan('attendance:account')->expectsQuestion('Email akun pribadi', strtoupper($email))
            ->expectsQuestion('Nama pemilik akun', 'Guru Uji')->expectsQuestion('Kata sandi', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)->doesntExpectOutputToContain($password)->assertSuccessful();
        $user = User::where('email', $email)->sole();
        self::assertFalse($user->is_operator);
        self::assertTrue(Hash::check($password, $user->password));
        $original = $user->getRawOriginal();
        $this->artisan('attendance:account')->expectsQuestion('Email akun pribadi', $email)->assertFailed();
        self::assertSame($original, $user->refresh()->getRawOriginal());
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('teaching_assignments', ['user_id' => $user->id]);
    }

    public function test_bad_password_confirmation_and_noninteractive_setup_do_not_create_accounts(): void
    {
        $email = strtolower($this->key()).'@example.test';
        $this->artisan('attendance:account', ['--no-interaction' => true])->assertFailed();
        $this->artisan('attendance:account')->expectsQuestion('Email akun pribadi', $email)
            ->expectsQuestion('Nama pemilik akun', 'Guru Uji')->expectsQuestion('Kata sandi', 'terlalu')->assertFailed();
        $this->artisan('attendance:account')->expectsQuestion('Email akun pribadi', $email)
            ->expectsQuestion('Nama pemilik akun', 'Guru Uji')->expectsQuestion('Kata sandi', bin2hex(random_bytes(16)))
            ->expectsQuestion('Ulangi kata sandi', 'berbeda')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_permission_is_explicit_scoped_to_one_verified_identity_and_revocable(): void
    {
        $user = $this->account();
        $user->is_operator = true;
        $user->save();
        $before = $user->refresh()->getRawOriginal();
        $other = $this->account();
        $args = ['action' => 'grant', 'user_id' => $user->id];
        $key = ['user_id' => $user->id, 'permission' => 'manage-attendance'];
        $this->artisan('attendance:permission', $args)->expectsQuestion('Email akun yang disetujui', $other->email)->assertFailed();
        $this->assertDatabaseMissing('user_permissions', $key);
        foreach ([1, 2] as $_) {
            $this->artisan('attendance:permission', $args)->expectsQuestion('Email akun yang disetujui', $user->email)->assertSuccessful();
        }
        self::assertSame(1, DB::table('user_permissions')->where($key)->count());
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $other->id]);
        $this->artisan('attendance:permission', ['action' => 'revoke', 'user_id' => $user->id])
            ->expectsQuestion('Email akun yang disetujui', $user->email)->assertSuccessful();
        $this->assertDatabaseMissing('user_permissions', $key);
        self::assertSame($before, $user->refresh()->getRawOriginal());
    }

    public function test_dry_run_writes_nothing_and_apply_is_idempotent_including_dated_assignments(): void
    {
        $user = $this->account();
        $a = $this->key(); $b = $this->key(); $s = $this->key(); $m = $this->key();
        $path = $this->csv(implode("\n", ["membership,$s,$a,2026-12-01,2026-12-02", "class,$a,Kelas A", "student,$s,Siswa Sintetis",
            "class,$b,Kelas B", "subject,$m,Mapel Sintetis,0", "membership,$s,$b,2026-12-03,",
            "assignment,$user->id,$a,2026-12-01,2026-12-02", "assignment,$user->id,$a,2026-12-03,", "assignment,$user->id,$b,2026-12-01,"]));
        $args = ['file' => $path];
        $this->artisan('attendance:setup', $args)->assertFailed();
        $this->artisan('attendance:setup', $args + ['--dry-run' => true, '--apply' => true])->assertFailed();
        $this->artisan('attendance:setup', $args + ['--dry-run' => true])->expectsOutputToContain('baru 9, identik 0')->assertSuccessful();
        $this->assertDatabaseMissing('classes', ['setup_key' => $a]);
        $this->assertDatabaseMissing('students', ['setup_key' => $s]);
        $this->assertDatabaseMissing('subjects', ['setup_key' => $m]);
        $this->assertDatabaseMissing('teaching_assignments', ['user_id' => $user->id]);
        $this->artisan('attendance:setup', $args + ['--apply' => true])->expectsOutputToContain('baru 9, identik 0')->assertSuccessful();
        $this->artisan('attendance:setup', $args + ['--apply' => true])->expectsOutputToContain('baru 0, identik 9')->assertSuccessful();
        $this->assertDatabaseHas('subjects', ['setup_key' => $m, 'is_active' => false]);
        $student = DB::table('students')->where('setup_key', $s)->value('id');
        self::assertSame(2, DB::table('class_memberships')->where('student_id', $student)->count());
        self::assertSame(3, DB::table('teaching_assignments')->where('user_id', $user->id)->count());
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $user->id]);

        $late = $this->key();
        $conflict = $this->csv("class,$late,Novo\nmembership,$s,$late,2026-11-30,2026-12-01");
        foreach (['--dry-run', '--apply'] as $mode) {
            $this->artisan('attendance:setup', ['file' => $conflict, $mode => true])->expectsOutputToContain('riwayat database')->assertFailed();
            $this->assertDatabaseMissing('classes', ['setup_key' => $late]);
        }
        $conflict = $this->csv("student,$late,Siswa Baru\nsubject,$m,Mapel Sintetis,1");
        $this->artisan('attendance:setup', ['file' => $conflict, '--apply' => true])->assertFailed();
        $this->assertDatabaseMissing('students', ['setup_key' => $late]);
        $this->assertDatabaseHas('subjects', ['setup_key' => $m, 'is_active' => false]);
    }

    public static function invalidBatches(): array
    {
        return [
            'ulang master' => ['class,C,Kelas'],
            'ulang periode' => ["membership,S,C,2026-12-01,\nmembership,S,C,2026-12-01,"],
            'kelas lain pada batas inklusif' => ["membership,S,C,2026-12-01,2026-12-02\nmembership,S,D,2026-12-02,"],
            'penugasan bertumpuk' => ["assignment,1,C,2026-12-02,\nassignment,1,C,2026-12-03,"],
            'tanggal invalid' => ['membership,S,C,2026-02-29,'],
            'rentang terbalik' => ['membership,S,C,2026-12-02,2026-12-01'],
            'referensi hilang' => ['membership,S,MISSING,2026-12-01,'],
            'akun hilang' => ['assignment,999999999999999999,C,2026-12-01,'],
            'status aktif ambigu' => ['subject,M,Mapel,yes'],
            'kutip rusak' => ['class,D,"tanpa penutup'],
            'izin via impor' => ['permission,1,manage-attendance'],
        ];
    }

    #[DataProvider('invalidBatches')]
    public function test_invalid_batch_cannot_leave_partial_rows(string $invalid): void
    {
        // Namespace privat supaya tidak bergantung pada data yang sudah ada.
        $prefix = $this->key();
        $csv = preg_replace('/(?<=,)(C|D|S|M|MISSING)(?=,)/', $prefix.'$1', "class,C,Kelas\nstudent,S,Siswa\n".$invalid);
        $this->artisan('attendance:setup', ['file' => $this->csv($csv), '--apply' => true])->assertFailed();
        $this->assertDatabaseMissing('classes', ['setup_key' => $prefix.'C']);
        $this->assertDatabaseMissing('students', ['setup_key' => $prefix.'S']);
    }
}