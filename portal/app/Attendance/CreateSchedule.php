<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CreateSchedule
{
    // Membatasi ukuran batch, daftar parameter SQL, dan lama memegang kunci; bukan batas semester.
    public const MAX_MEETINGS = 128;

    public function handle(User $guru, array $input): int
    {
        $errors = [];
        $classId = self::positiveId($input['class_id'] ?? null);
        $subjectId = self::positiveId($input['subject_id'] ?? null);
        if ($classId === null) {
            $errors['class_id'] = 'Pilih kelas yang ditugaskan kepada Anda.';
        }
        if ($subjectId === null) {
            $errors['subject_id'] = 'Pilih mata pelajaran aktif.';
        }
        try {
            $rule = ScheduleDefinition::fromForm($input);
        } catch (InvalidSchedule $invalid) {
            throw new InvalidSchedule($errors + $invalid->errors);
        }
        if ($errors !== []) {
            throw new InvalidSchedule($errors);
        }

        $dates = [];
        foreach ($rule->dates() as $date) {
            if (count($dates) === self::MAX_MEETINGS) {
                throw new InvalidSchedule(['end_date' => 'Maksimal '.self::MAX_MEETINGS.' pertemuan per pengiriman. Bagi rentang tanggal dan kirim terpisah.']);
            }
            $dates[] = $date->format('Y-m-d');
        }

        $teacherId = $guru->getKey();
        return DB::transaction(function (Connection $db) use ($teacherId, $classId, $subjectId, $rule, $dates): int {
            // Urutan tetap, juga bila belum ada pertemuan: guru -> kelas -> mapel.
            // Locking reads sesudahnya melihat commit terbaru, bukan snapshot awal REPEATABLE READ.
            if ($db->table('users')->where('id', $teacherId)->lockForUpdate()->first(['id']) === null) {
                throw new AuthorizationException('Akun guru tidak tersedia.');
            }
            if ($db->table('classes')->where('id', $classId)->lockForUpdate()->first(['id']) === null) {
                throw new InvalidSchedule(['class_id' => 'Kelas tidak tersedia dalam penugasan Anda.']);
            }
            $subject = $db->table('subjects')->where('id', $subjectId)->sharedLock()->first(['is_active']);
            if ($db->table('user_permissions')->where('user_id', $teacherId)->where('permission', 'manage-attendance')
                ->sharedLock()->first(['user_id']) === null) {
                throw new AuthorizationException('Anda tidak memiliki izin mengelola absensi.');
            }
            if (!$subject?->is_active) {
                throw new InvalidSchedule(['subject_id' => 'Mata pelajaran tidak tersedia atau sudah tidak aktif.']);
            }

            $today = Carbon::today(ScheduleDefinition::TIMEZONE)->toDateString();
            $assignments = $db->table('teaching_assignments')->where('user_id', $teacherId)->where('class_id', $classId)
                ->where('start_date', '<=', max($today, end($dates)))
                ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', min($today, $dates[0])))
                ->sharedLock()->get(['start_date', 'end_date']);
            foreach ([$today, ...$dates] as $day) {
                if (!$assignments->contains(static fn (object $a) => $a->start_date <= $day && ($a->end_date === null || $day <= $a->end_date))) {
                    throw new InvalidSchedule(['class_id' => "Kelas tidak tersedia dalam penugasan Anda pada $day."]);
                }
            }

            $conflict = $db->table('meetings')->whereIn('date', $dates)
                ->where(fn (Builder $q) => $q->where('teacher_id', $teacherId)->orWhere('class_id', $classId))
                ->where('start_time', '<', $rule->endTime)->where('end_time', '>', $rule->startTime)
                ->orderBy('date')->sharedLock()->first(['date']);
            if ($conflict !== null) {
                throw new InvalidSchedule(['start_time' => "Jadwal bentrok dengan pertemuan guru atau kelas pada {$conflict->date}."]);
            }

            $slot = ['teacher_id' => $teacherId, 'class_id' => $classId, 'subject_id' => $subjectId,
                'start_time' => $rule->startTime, 'end_time' => $rule->endTime, 'period' => $rule->period];
            $scheduleId = $db->table('schedules')->insertGetId($slot + ['kind' => $rule->kind,
                'date' => $rule->kind === 'once' ? $dates[0] : null, 'weekday' => $rule->weekday,
                'start_date' => $rule->startDate->format('Y-m-d'), 'end_date' => $rule->endDate->format('Y-m-d')]);
            $db->table('meetings')->insert(array_map(static fn (string $day) => $slot + ['schedule_id' => $scheduleId, 'date' => $day], $dates));

            // Bekukan seluruh roster dalam satu pembacaan terkunci. DISTINCT menangani dua masa keanggotaan yang beririsan.
            $roster = $db->table('meetings as m')->join('class_memberships as cm', 'cm.class_id', '=', 'm.class_id')
                ->where('m.schedule_id', $scheduleId)->whereColumn('cm.start_date', '<=', 'm.date')
                ->where(fn (Builder $q) => $q->whereNull('cm.end_date')->orWhereColumn('cm.end_date', '>=', 'm.date'))
                ->select('m.id', 'cm.student_id')->distinct()->sharedLock();
            $db->table('meeting_rosters')->insertUsing(['meeting_id', 'student_id'], $roster);

            return $scheduleId;
        }, 3);
    }

    private static function positiveId(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $id = (int) $value;
        return $id > 0 && (string) $id === (string) $value ? $id : null;
    }
}