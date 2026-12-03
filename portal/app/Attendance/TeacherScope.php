<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TeacherScope
{
    private function assignmentsOn(User $user, string $date): Builder
    {
        return DB::table('teaching_assignments')->select('class_id')
            ->where('user_id', $user->getKey())->where('start_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date));
    }

    private function currentAssignments(User $user): Builder
    {
        return $this->assignmentsOn($user, Carbon::today(ScheduleDefinition::TIMEZONE)->toDateString())
            ->whereExists(DB::table('user_permissions')->selectRaw('1')
                ->whereColumn('user_permissions.user_id', 'teaching_assignments.user_id')
                ->where('permission', 'manage-attendance'));
    }

    public function classes(User $user): Collection
    {
        return DB::table('classes')->whereIn('id', $this->currentAssignments($user))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'name as class_name'])
            ->each(static function (object $class): void {
                // Penugasan melekat pada kelas, bukan satu mapel tetap.
                $class->subject = 'Mapel sesuai jadwal';
            });
    }

    public function allowsClassOn(User $user, int $classId, string $date): bool
    {
        return $this->currentAssignments($user)->where('class_id', $classId)
            ->whereIn('class_id', $this->assignmentsOn($user, $date))->exists();
    }

    public function students(User $user, ?int $classId = null): Collection
    {
        $today = Carbon::today(ScheduleDefinition::TIMEZONE)->toDateString();

        return DB::table('class_memberships as cm')->join('students', 'students.id', '=', 'cm.student_id')
            ->join('classes', 'classes.id', '=', 'cm.class_id')
            ->whereIn('cm.class_id', $this->currentAssignments($user))
            ->when($classId !== null, fn (Builder $q) => $q->where('cm.class_id', $classId))
            ->where('cm.start_date', '<=', $today)
            ->where(fn (Builder $q) => $q->whereNull('cm.end_date')->orWhere('cm.end_date', '>=', $today))
            ->distinct()->orderBy('students.name')->orderBy('students.id')
            ->get(['students.id', 'students.name', 'cm.class_id', 'classes.name as class_name']);
    }

    public function meetings(User $user): Builder
    {
        // Perlu dua penugasan yang berlaku (boleh baris yang sama): hak yang telah
        // dicabut menutup riwayat; penugasan baru tidak membuka tanggal sebelum masa tugas.
        return DB::table('meetings')->join('classes', 'classes.id', '=', 'meetings.class_id')
            ->join('subjects', 'subjects.id', '=', 'meetings.subject_id')
            ->select('meetings.*', 'classes.name as class_name', 'subjects.name as subject')
            ->where('meetings.teacher_id', $user->getKey())
            ->whereIn('meetings.class_id', $this->currentAssignments($user))
            ->whereExists(DB::table('teaching_assignments as dated')->selectRaw('1')
                ->whereColumn('dated.user_id', 'meetings.teacher_id')->whereColumn('dated.class_id', 'meetings.class_id')
                ->whereColumn('dated.start_date', '<=', 'meetings.date')
                ->where(fn (Builder $q) => $q->whereNull('dated.end_date')->orWhereColumn('dated.end_date', '>=', 'meetings.date')));
    }

    public function meeting(User $user, int $id): object
    {
        $meeting = $this->meetings($user)->where('meetings.id', $id)->first();
        abort_if($meeting === null, 404, 'Pertemuan tidak tersedia.');

        return $this->presentMeeting($meeting);
    }

    /** Bentuk untuk Blade; meetings() tetap mengembalikan builder dengan kolom mentah. */
    public function presentMeeting(object $meeting): object
    {
        $meeting->date = Carbon::parse($meeting->date, ScheduleDefinition::TIMEZONE);
        $meeting->start = substr($meeting->start_time, 0, 5);
        $meeting->end = substr($meeting->end_time, 0, 5);
        $meeting->recorded = (bool) $meeting->recorded;
        $meeting->version = (int) $meeting->version;

        return $meeting;
    }
}