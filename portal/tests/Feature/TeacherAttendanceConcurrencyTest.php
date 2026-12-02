<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TeacherAttendanceConcurrencyTest extends TestCase
{
    private Connection $a;
    private Connection $b;
    private User $teacher;
    private int $classId;
    private int $subject;
    private int $student;
    private int $schedule;
    private int $meeting;
    private bool $fixtureCommitted = false;

    protected function setUp(): void
    {
        parent::setUp(); // Guard .env.testing sebelum koneksi dibuka; jangan gunakan DatabaseTransactions.
        $this->a = DB::connection();
        $this->b = DB::build(['name' => 'attendance_contender'] + config('database.connections.mysql'));
        self::assertNotSame((int) $this->a->scalar('SELECT CONNECTION_ID()'), (int) $this->b->scalar('SELECT CONNECTION_ID()'));
        $this->b->statement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->a->transaction(function (Connection $db): void {
            $day = '2000-01-03'; // Pertemuan lampau; penugasan masih berlaku hari ini.
            $tag = bin2hex(random_bytes(8));
            $this->teacher = User::create(['name' => 'Guru uji '.$tag, 'email' => $tag.'@example.test', 'password' => bin2hex(random_bytes(24))]);
            $who = ['user_id' => $this->teacher->getKey()];
            $db->table('user_permissions')->insert($who + ['permission' => 'manage-attendance']);
            $this->classId = $db->table('classes')->insertGetId(['name' => 'Kelas uji '.$tag]);
            $this->subject = $db->table('subjects')->insertGetId(['name' => 'Mapel uji '.$tag]);
            $this->student = $db->table('students')->insertGetId(['name' => 'Siswa fiktif '.$tag]);
            $db->table('teaching_assignments')->insert($who + ['class_id' => $this->classId, 'start_date' => $day]);
            $slot = ['teacher_id' => $this->teacher->getKey(), 'class_id' => $this->classId, 'subject_id' => $this->subject,
                'date' => $day, 'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1'];
            $this->schedule = $db->table('schedules')->insertGetId($slot + ['kind' => 'once', 'start_date' => $day, 'end_date' => $day]);
            $this->meeting = $db->table('meetings')->insertGetId($slot + ['schedule_id' => $this->schedule]);
            $db->table('meeting_rosters')->insert(['meeting_id' => $this->meeting, 'student_id' => $this->student]);
        });
        $this->fixtureCommitted = true;
        $this->actingAs($this->teacher, 'web');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->b)) {
                $this->b->rollBack(0);
                DB::purge($this->b->getName());
            }
            if (isset($this->a)) {
                $this->a->rollBack(0);
            }
            if ($this->fixtureCommitted) {
                $this->a->transaction(function (Connection $db): void {
                    foreach (['attendance_corrections', 'attendance_records', 'meeting_rosters'] as $table) {
                        $db->table($table)->where('meeting_id', $this->meeting)->delete();
                    }
                    foreach (['meetings' => $this->meeting, 'schedules' => $this->schedule, 'students' => $this->student] as $table => $id) {
                        $db->table($table)->where('id', $id)->delete();
                    }
                    foreach (['teaching_assignments', 'user_permissions'] as $table) {
                        $db->table($table)->where('user_id', $this->teacher->getKey())->delete();
                    }
                    foreach (['users' => $this->teacher->getKey(), 'subjects' => $this->subject, 'classes' => $this->classId] as $table => $id) {
                        $db->table($table)->where('id', $id)->delete();
                    }
                });
            }
        } finally {
            parent::tearDown();
        }
    }

    private function form(int $version, string $status): array
    {
        return ['version' => $version, 'attendance' => [$this->student => ['status' => $status, 'note' => 'Catatan '.$status]],
            'reason' => 'Koreksi '.$status];
    }

    public static function isolationLevels(): array
    {
        return [['READ COMMITTED'], ['REPEATABLE READ']];
    }

    #[DataProvider('isolationLevels')]
    public function test_two_competing_puts_from_version_one_have_one_winner_and_one_new_audit(string $isolation): void
    {
        $url = route('teacher.attendance.save', $this->meeting);
        $this->putJson($url, $this->form(0, 'present'))->assertOk()->assertJsonPath('version', 1);
        $this->b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
        $this->a->beginTransaction();
        $this->putJson($url, $this->form(1, 'sick'))->assertOk()->assertJsonPath('version', 2); // A masih memegang kunci.
        self::assertSame(1, (int) $this->b->table('meetings')->where('id', $this->meeting)->value('version'));

        // B benar-benar mencoba FOR UPDATE saat A belum commit. Setelah lock timeout MySQL,
        // Laravel mengulang transaksi *dalam PUT yang sama*. Lepaskan A tepat sebelum retry itu.
        $attempts = 0;
        $lastSql = '';
        $this->b->beforeExecuting(static function (string $sql) use (&$lastSql): void {
            $lastSql = $sql; // SQL tanpa binding; timeout pada UPDATE baris anak bukan bukti kunci versi.
        });
        $this->b->beforeStartingTransaction(function () use (&$attempts, &$lastSql): void {
            if (++$attempts === 2) {
                self::assertStringContainsString('from `meetings`', $lastSql);
                self::assertStringContainsString('for update', $lastSql);
                $this->a->commit();
            }
        });
        DB::usingConnection($this->b->getName(), fn () => $this->putJson($url, $this->form(1, 'absent')))
            ->assertStatus(409)->assertJsonValidationErrors('version')->assertDontSee('Catatan absent');
        self::assertSame(2, $attempts);
        self::assertSame(0, $this->a->transactionLevel());
        self::assertSame(2, (int) $this->b->table('meetings')->where('id', $this->meeting)->value('version'));
        $row = $this->b->table('attendance_records')->where('meeting_id', $this->meeting)->sole();
        self::assertSame([$this->student, 'sick', 'Catatan sick', $this->teacher->getKey()],
            [(int) $row->student_id, $row->status, $row->note, (int) $row->recorded_by]);
        $audit = $this->b->table('attendance_corrections')->where('meeting_id', $this->meeting)->orderBy('version')->get();
        self::assertSame([[1, null, 'present', null, 'Catatan present', null],
            [2, 'present', 'sick', 'Catatan present', 'Catatan sick', 'Koreksi sick']],
            $audit->map(fn ($r) => [(int) $r->version, $r->old_status, $r->new_status, $r->old_note, $r->new_note, $r->reason])->all());
    }

    public function test_get_holds_a_shared_meeting_lock_until_rows_and_history_have_been_read(): void
    {
        $url = route('teacher.attendance', $this->meeting);
        $this->putJson($url, $this->form(0, 'present'))->assertOk();
        $probed = false;
        $this->a->beforeExecuting(function (string $sql) use (&$probed): void {
            if ($probed || !str_contains($sql, 'from `attendance_corrections`')) {
                return;
            }
            $probed = true; // GET sudah membaca versi dan baris, belum membaca riwayat.
            self::assertGreaterThan(0, $this->a->transactionLevel());
            $this->b->transaction(function (Connection $db): void {
                $meeting = $db->table('meetings')->where('id', $this->meeting);
                self::assertSame(1, (int) (clone $meeting)->sharedLock()->value('version')); // Pembaca kedua boleh masuk.
                try {
                    (clone $meeting)->lockForUpdate()->firstOrFail();
                    self::fail('Penulis memperoleh kunci sebelum GET selesai membaca riwayat.');
                } catch (QueryException $error) {
                    self::assertSame(1205, (int) $error->errorInfo[1]); // Timeout InnoDB, bukan kegagalan koneksi/izin.
                }
            });
        });
        $this->a->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $page = $this->get($url)->assertOk();
        self::assertTrue($probed);
        self::assertSame(1, $page->viewData('meeting')->version);
        self::assertSame('present', $page->viewData('records')->sole()->status);
        self::assertStringContainsString('Pencatatan awal: Hadir', $page->viewData('history')->sole()->description);

        DB::usingConnection($this->b->getName(), fn () => $this->putJson($url, $this->form(1, 'sick')))
            ->assertOk()->assertJsonPath('version', 2);
        $next = $this->get($url)->assertOk();
        self::assertSame(2, $next->viewData('meeting')->version);
        self::assertSame('sick', $next->viewData('records')->sole()->status);
        self::assertCount(2, $next->viewData('history'));
        self::assertStringContainsString('Hadir → Sakit. Alasan: Koreksi sick', $next->viewData('history')->first()->description);
    }
}