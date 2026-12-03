<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Attendance\CreateSchedule;
use App\Attendance\InvalidSchedule;
use App\Attendance\ScheduleDefinition;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TeacherScheduleConcurrencyTest extends TestCase
{
    public static function races(): array
    {
        return [
            'READ COMMITTED: satu guru, kelas berbeda' => ['READ COMMITTED', true],
            'READ COMMITTED: satu kelas, guru berbeda' => ['READ COMMITTED', false],
            'REPEATABLE READ: satu guru, kelas berbeda' => ['REPEATABLE READ', true],
            'REPEATABLE READ: satu kelas, guru berbeda' => ['REPEATABLE READ', false],
        ];
    }

    #[DataProvider('races')]
    public function test_concurrent_store_waits_for_shared_resource_then_sees_committed_overlap(string $isolation, bool $sameTeacher): void
    {
        $a = DB::connection();
        // Konfigurasi yang sama persis, diperiksa oleh Tests\TestCase sebelum membuka koneksi.
        $b = DB::build(['name' => 'schedule_contender'] + config('database.connections.mysql'));
        $teachers = $classes = $subjects = [];
        $action = new CreateSchedule();

        try {
            self::assertNotEquals($a->selectOne('SELECT CONNECTION_ID() AS id')->id, $b->selectOne('SELECT CONNECTION_ID() AS id')->id);
            $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');

            // Fixture perlu terlihat di kedua koneksi. Commit hanya ID baru milik tes ini.
            $a->transaction(function () use ($a, &$teachers, &$classes, &$subjects): void {
                foreach ([1, 2] as $i) {
                    $tag = bin2hex(random_bytes(10));
                    $teachers[] = $guru = User::create(['name' => 'Guru uji '.$tag, 'email' => $tag.'@example.test', 'password' => bin2hex(random_bytes(24))]);
                    $a->table('user_permissions')->insert(['user_id' => $guru->id, 'permission' => 'manage-attendance']);
                    $classes[] = $a->table('classes')->insertGetId(['name' => 'Kelas uji '.$tag]);
                    $subjects[] = $a->table('subjects')->insertGetId(['name' => 'Mapel uji '.$tag, 'is_active' => true]);
                }
                foreach ($teachers as $guru) {
                    foreach ($classes as $classId) {
                        $a->table('teaching_assignments')->insert(['user_id' => $guru->id, 'class_id' => $classId, 'start_date' => '2000-01-01']);
                    }
                }
            });
            $slot = ['kind' => 'once', 'date' => now(ScheduleDefinition::TIMEZONE)->toDateString(),
                'start_time' => '07:30', 'end_time' => '09:00', 'period' => '1-2'];
            $first = $slot + ['class_id' => $classes[0], 'subject_id' => $subjects[0]];
            $second = $slot + ['class_id' => $classes[$sameTeacher ? 1 : 0], 'subject_id' => $subjects[1]];
            $contender = $teachers[$sameTeacher ? 0 : 1];
            $attempt = fn () => DB::usingConnection($b->getName(), fn () => $action->handle($contender, $second));
            $ids = array_map(fn (User $u) => $u->id, $teachers);

            $b->beginTransaction();
            self::assertSame(0, $b->table('meetings')->whereIn('teacher_id', $ids)->count()); // Buka snapshot sebelum A menulis.
            $a->beginTransaction();
            $winner = $action->handle($teachers[0], $first); // Savepoint; A masih memegang kunci sampai commit luar.
            try {
                $attempt();
                self::fail('Kiriman B semestinya menunggu A, bukan membuat jadwal.');
            } catch (PDOException $error) {
                // Laravel membungkus lock timeout pada transaksi bersarang; periksa pernyataan yang benar-benar tertahan.
                $query = $error instanceof QueryException ? $error : $error->getPrevious();
                self::assertInstanceOf(QueryException::class, $query);
                self::assertSame(1205, (int) $query->errorInfo[1]);
                self::assertStringContainsString($sameTeacher ? '`users`' : '`classes`', $query->getSql());
            }
            $a->commit();
            // Jangan buka transaksi B baru: pada REPEATABLE READ pembacaan biasa masih melihat nol.
            self::assertSame($isolation === 'REPEATABLE READ' ? 0 : 1, $b->table('meetings')->whereIn('teacher_id', $ids)->count());
            try {
                $attempt();
                self::fail('Kiriman B semestinya membaca bentrok yang baru di-commit A.');
            } catch (InvalidSchedule $error) {
                self::assertArrayHasKey('start_time', $error->errors);
            }
            $b->rollBack();
            self::assertSame($winner, $a->table('schedules')->whereIn('teacher_id', $ids)->sole()->id);
            self::assertSame($winner, $a->table('meetings')->whereIn('teacher_id', $ids)->sole()->schedule_id);
        } finally {
            $b->rollBack(0);
            $a->rollBack(0);
            DB::purge($b->getName());
            $ids = array_map(fn (User $u) => $u->id, $teachers);
            $a->transaction(function () use ($a, $ids, $subjects, $classes): void {
                foreach (['meetings', 'schedules'] as $table) {
                    $a->table($table)->whereIn('teacher_id', $ids)->delete();
                }
                foreach (['teaching_assignments', 'user_permissions'] as $table) {
                    $a->table($table)->whereIn('user_id', $ids)->delete();
                }
                $a->table('users')->whereIn('id', $ids)->delete();
                $a->table('subjects')->whereIn('id', $subjects)->delete();
                $a->table('classes')->whereIn('id', $classes)->delete();
            });
        }
    }
}