<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TeacherReport
{
    public function __construct(private readonly TeacherScope $scope) {}

    /** Kontrak bersama layar dan ekspor: filter kanonis, kelas berizin, pertemuan, dan baris AttendanceSummary. */
    public function forRequest(User $user, array $query): array
    {
        return DB::transaction(function () use ($user, $query): array {
            Gate::forUser($user)->authorize('manage-attendance');
            $filters = $this->filters($query);
            ['period' => $period, 'date' => $date, 'month' => $month, 'class_id' => $classId] = $filters;
            $first = $period === 'day' ? $date : $month.'-01';
            $last = $period === 'day' ? $date : Carbon::parse($first, ScheduleDefinition::TIMEZONE)->endOfMonth()->toDateString();

            $classes = $this->scope->classes($user);
            if ($classId !== '') {
                abort_unless($classes->contains(fn (object $c) => (string) $c->id === $classId), 404, 'Kelas tidak tersedia.');
                // Hak saat ini saja tidak membuka masa sebelum penugasan. Untuk laporan
                // bulanan, penugasan bisa mulai DAN selesai di tengah bulan tersebut.
                $overlaps = DB::table('teaching_assignments')->where('user_id', $user->getKey())->where('class_id', $classId)
                    ->where('start_date', '<=', $last)
                    ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $first))->exists();
                abort_unless($overlaps, 404, 'Kelas tidak tersedia.');
            }

            // Kolom DATE sudah berupa hari lokal WITA. Kedua kueri membaca snapshot
            // yang sama dan mewarisi izin guru pada setiap tanggal pertemuan.
            $scoped = $this->scope->meetings($user)->whereBetween('meetings.date', [$first, $last])
                ->when($classId !== '', fn (Builder $q) => $q->where('meetings.class_id', $classId));
            $meetings = (clone $scoped)->orderBy('meetings.date')->orderBy('meetings.start_time')->orderBy('meetings.id')
                ->get()->map(fn (object $m) => (object) Arr::only((array) $this->scope->presentMeeting($m), [
                    'id', 'class_id', 'date', 'start', 'end', 'subject', 'class_name', 'period', 'recorded',
                ]));

            $roster = $scoped->join('meeting_rosters as r', 'r.meeting_id', '=', 'meetings.id')
                ->join('students as s', 's.id', '=', 'r.student_id')
                ->leftJoin('attendance_records as a', fn (JoinClause $join) => $join->on('a.meeting_id', '=', 'r.meeting_id')
                    // Abaikan status parsial tanpa menghilangkan siswa dari roster.
                    ->on('a.student_id', '=', 'r.student_id')->where('meetings.recorded', true))
                ->select('r.meeting_id', 'r.student_id', 's.name as student_name', 'meetings.class_id', 'classes.name as class_name',
                    'meetings.date', 'a.status')
                ->orderBy('classes.name')->orderBy('meetings.class_id')->orderBy('s.name')->orderBy('r.student_id')
                ->cursor()->map(static fn (object $row) => (array) $row);
            // Sesuai Blade saat ini, roster tanpa catatan tetap «belum dicatat», termasuk jadwal mendatang.
            $rows = collect(AttendanceSummary::summarize($roster, $period, $period === 'day' ? $date : $month, $classId));

            return compact('filters', 'classes', 'meetings', 'rows');
        });
    }

    private function filters(array $query): array
    {
        $today = Carbon::today(ScheduleDefinition::TIMEZONE);
        $defaults = ['period' => 'day', 'date' => $today->toDateString(), 'month' => $today->format('Y-m'), 'class_id' => ''];
        abort_if(array_diff_key($query, $defaults) !== [], 422, 'Filter tidak tersedia.');
        $filters = array_replace($defaults, $query);
        abort_unless(in_array($filters['period'], ['day', 'month'], true), 422, 'Periode tidak valid.');
        abort_unless(is_string($filters['date']) && preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $filters['date'], $d)
            && checkdate((int) $d[2], (int) $d[3], (int) $d[1]), 422, 'Tanggal tidak valid.');
        abort_unless(is_string($filters['month']) && preg_match('/\A[1-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/', $filters['month']), 422, 'Bulan tidak valid.');

        // Middleware web mengubah opsi kosong pada select kelas menjadi null.
        $id = $filters['class_id'] ?? '';
        abort_unless($id === '' || ((is_string($id) || is_int($id)) && preg_match('/\A[1-9][0-9]*\z/', (string) $id)),
            422, 'ID kelas tidak valid.');
        $filters['class_id'] = (string) $id;

        return $filters;
    }
}