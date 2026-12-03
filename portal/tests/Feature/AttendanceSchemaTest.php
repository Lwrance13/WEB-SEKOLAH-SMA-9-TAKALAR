<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AttendanceSchemaTest extends TestCase
{
    use DatabaseTransactions;

    private function fixture(): array
    {
        $user = User::create(['name' => 'Guru Uji', 'email' => bin2hex(random_bytes(10)).'@example.test', 'password' => bin2hex(random_bytes(16))]);
        $context = [
            'teacher_id' => $user->id,
            'class_id' => DB::table('classes')->insertGetId(['name' => 'Kelas Uji']),
            'subject_id' => DB::table('subjects')->insertGetId(['name' => 'Mapel Uji']),
            'date' => '2026-10-10', 'start_time' => '07:00', 'end_time' => '08:00', 'period' => 'Jam 1',
        ];
        $schedule = DB::table('schedules')->insertGetId($context + ['kind' => 'once', 'start_date' => $context['date'], 'end_date' => $context['date']]);
        $meeting = DB::table('meetings')->insertGetId($context + ['schedule_id' => $schedule]);
        $student = DB::table('students')->insertGetId(['name' => 'Siswa Uji']);

        return [$context, ['meeting_id' => $meeting, 'student_id' => $student]];
    }

    private function rejected(int $mysqlCode, callable $operation): void
    {
        try {
            $operation();
            self::fail('Database menerima pelanggaran constraint.');
        } catch (QueryException $e) {
            self::assertSame($mysqlCode, $e->errorInfo[1]);
        }
    }

    public function test_roster_survives_transfer_and_meeting_starts_unrecorded(): void
    {
        [$context, $pair] = $this->fixture();
        $this->assertDatabaseHas('meetings', ['id' => $pair['meeting_id'], 'version' => 0, 'recorded' => false]);
        $this->assertDatabaseHas('subjects', ['id' => $context['subject_id'], 'is_active' => true]);
        DB::table('class_memberships')->insert(['student_id' => $pair['student_id'], 'class_id' => $context['class_id'], 'start_date' => '2026-10-01', 'end_date' => $context['date']]);
        DB::table('meeting_rosters')->insert($pair);
        $nextClass = DB::table('classes')->insertGetId(['name' => 'Kelas Berikutnya']);
        DB::table('class_memberships')->insert(['student_id' => $pair['student_id'], 'class_id' => $nextClass, 'start_date' => '2026-10-11']);

        $this->assertDatabaseHas('meeting_rosters', $pair);
        $this->assertDatabaseHas('meetings', ['id' => $pair['meeting_id'], 'class_id' => $context['class_id']]);
        $this->assertDatabaseMissing('attendance_records', $pair);
        $this->rejected(1062, fn () => DB::table('meeting_rosters')->insert($pair));
        $this->rejected(1451, fn () => DB::table('meetings')->where('id', $pair['meeting_id'])->delete());
    }

    public function test_record_requires_the_exact_roster_pair_and_audit_protects_the_original_record(): void
    {
        [$context, $pair] = $this->fixture();
        [, $other] = $this->fixture();
        DB::table('meeting_rosters')->insert([$other, $pair]);
        $record = $pair + ['recorded_by' => $context['teacher_id'], 'status' => 'absent'];
        $this->rejected(1452, fn () => DB::table('attendance_records')->insert(array_replace($record, ['student_id' => $other['student_id']])));
        DB::table('attendance_records')->insert($record);
        $this->rejected(1062, fn () => DB::table('attendance_records')->insert($record));
        $this->rejected(1451, fn () => DB::table('meeting_rosters')->where($pair)->delete());

        $audit = $pair + ['actor_id' => $context['teacher_id'], 'old_status' => 'absent', 'new_status' => 'excused', 'reason' => 'Koreksi uji', 'version' => 2];
        DB::table('attendance_records')->where($pair)->update(['status' => 'excused']);
        DB::table('attendance_corrections')->insert($audit);
        $this->assertDatabaseHas('attendance_corrections', $audit);
        $this->rejected(1451, fn () => DB::table('attendance_records')->where($pair)->delete());
    }

    public function test_permission_pair_is_unique_and_assignments_keep_separate_periods(): void
    {
        [$context] = $this->fixture();
        $permission = ['user_id' => $context['teacher_id'], 'permission' => 'manage-attendance'];
        DB::table('user_permissions')->insert($permission);
        $this->rejected(1062, fn () => DB::table('user_permissions')->insert($permission));
        $assignment = ['user_id' => $context['teacher_id'], 'class_id' => $context['class_id']];
        DB::table('teaching_assignments')->insert($assignment + ['start_date' => '2026-01-01', 'end_date' => '2026-03-31']);
        DB::table('teaching_assignments')->insert($assignment + ['start_date' => '2026-05-01', 'end_date' => null]);
        self::assertSame(2, DB::table('teaching_assignments')->where($assignment)->count());
    }
}