<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecordAttendance
{
    public function __construct(private readonly TeacherScope $scope) {}

    public function handle(User $teacher, int $id, array $form, bool $ambiguousForm): array
    {
        return DB::transaction(function () use ($teacher, $id, $form, $ambiguousForm): array {
            // Satu kunci untuk semua penulis. Jangan memakai versi dari GET atau membaca
            // snapshot sebelum penulis pertama melepaskan kuncinya.
            $meeting = $this->scope->meetings($teacher)->where('meetings.id', $id)->lockForUpdate()->first();
            abort_if($meeting === null, 404, 'Pertemuan tidak tersedia.');

            // Jangan menafsirkan versi atau mem-flash isian yang sudah ambigu di jaringan.
            if ($ambiguousForm) {
                return self::invalid('Formulir memuat kolom berulang atau tidak valid. Isi ulang absensi.');
            }
            $version = (int) $meeting->version;
            $recorded = (bool) $meeting->recorded;
            $ids = DB::table('meeting_rosters')->where('meeting_id', $id)->orderBy('student_id')->pluck('student_id')->all();
            $result = AttendanceSubmission::validate($form, $ids, $version, $recorded);
            if (!$result['ok'] && $result['category'] === 'conflict') {
                return $result;
            }
            $start = Carbon::parse($meeting->date.' '.$meeting->start_time, ScheduleDefinition::TIMEZONE);
            if (Carbon::now(ScheduleDefinition::TIMEZONE)->lt($start)) {
                return self::invalid('Pertemuan belum dimulai. Absensi dapat disimpan mulai '.$start->format('d/m/Y H:i').' WITA.');
            }
            if (!$result['ok']) {
                // Hanya konteks server ini yang boleh dipakai untuk mengisi kembali form.
                return $result + ['ids' => $ids, 'version' => $version, 'recorded' => $recorded];
            }

            $existing = DB::table('attendance_records')->where('meeting_id', $id)
                ->get(['student_id', 'status', 'note'])->keyBy('student_id');
            // FK gabungan menjamin semua baris berasal dari roster pertemuan ini.
            if ($existing->count() !== ($recorded ? count($ids) : 0)) {
                return self::invalid('Data absensi pertemuan tidak lengkap. Hubungi operator.');
            }

            $next = $version + 1;
            $now = now();
            $audit = $initial = [];
            foreach ($result['records'] as $row) {
                $old = $existing->get($row['student_id']);
                if ($old !== null && $old->status === $row['status'] && $old->note === $row['note']) {
                    continue;
                }
                $key = ['meeting_id' => $id, 'student_id' => $row['student_id']];
                $values = ['status' => $row['status'], 'note' => $row['note'], 'recorded_by' => $teacher->getKey(), 'updated_at' => $now];
                if ($old === null) {
                    $initial[] = $key + $values + ['created_at' => $now];
                } else {
                    DB::table('attendance_records')->where($key)->update($values);
                }
                $audit[] = $key + [
                    'old_status' => $old?->status, 'new_status' => $row['status'],
                    'old_note' => $old?->note, 'new_note' => $row['note'], 'actor_id' => $teacher->getKey(),
                    'reason' => $result['reason'], 'version' => $next, 'created_at' => $now,
                ];
            }
            if ($audit === []) {
                return ['ok' => true, 'version' => $version, 'changed' => false];
            }
            if ($initial !== []) {
                DB::table('attendance_records')->insert($initial);
            }
            DB::table('attendance_corrections')->insert($audit);
            DB::table('meetings')->where('id', $id)->update(['recorded' => true, 'version' => $next]);

            return ['ok' => true, 'version' => $next, 'changed' => true];
        }, 3);
    }

    private static function invalid(string $message): array
    {
        return ['ok' => false, 'category' => 'validation', 'errors' => ['attendance' => $message]];
    }
}