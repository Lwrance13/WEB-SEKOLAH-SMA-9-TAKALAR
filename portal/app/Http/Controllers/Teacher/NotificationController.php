<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\ScheduleDefinition;
use App\Attendance\TeacherScope;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class NotificationController
{
    private const LIMIT = 50;
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store'];
    private const NON_PRESENT = ['absent', 'excused', 'sick'];
    private const DISABLED = 'Pengiriman belum diaktifkan. Sekolah belum menyetujui kanal pengiriman. Verifikasi wali dan persetujuan untuk mengirim pesan belum tersedia. Tidak ada pesan yang dikirim.';

    public function __construct(private readonly TeacherScope $scope) {}

    public function index(Request $request): Response
    {
        $guru = $this->teacher($request);
        $notifications = $this->records($guru)->join('students', 'students.id', '=', 'r.student_id')
            ->whereIn('a.status', self::NON_PRESENT)
            ->select('meetings.date', 'meetings.start_time', 'meetings.period',
                'classes.name as class_name', 'subjects.name as subject', 'students.name as student_name')
            ->orderByDesc('meetings.date')->orderByDesc('meetings.start_time')->orderByDesc('meetings.id')->orderBy('r.student_id')
            ->limit(self::LIMIT)->get()->map(static fn (object $row): object => (object) [
                'student' => (object) ['name' => $row->student_name],
                'meeting' => (object) ['class_name' => $row->class_name, 'subject' => $row->subject,
                    'date' => Carbon::parse($row->date, ScheduleDefinition::TIMEZONE), 'start' => substr($row->start_time, 0, 5),
                    'period' => $row->period],
            ]);

        // View demo memiliki form kirim; view ini hanya menerima data untuk dibaca.
        return response()->view('teacher.notifications-disabled', [
            'guru' => (object) $guru->only(['name', 'email']), 'notifications' => $notifications,
            'disabled' => self::DISABLED, 'limit' => self::LIMIT,
        ], 200, self::PRIVATE_HEADERS);
    }

    public function send(Request $request): Response|JsonResponse
    {
        $guru = $this->teacher($request);
        $body = ($request->isJson() ? $request->json() : $request->request)->all(); // Bukan query string.
        $meeting = $this->number($body['meeting_id'] ?? null, 1);
        $student = $this->number($body['student_id'] ?? null, 1);
        $version = $this->number($body['version'] ?? null, 0);
        if ($meeting === null || $student === null || $version === null) {
            return $this->reject($request, 422, 'Pertemuan, siswa, dan versi absensi harus valid.');
        }

        // Baca pasangan dan versi dalam satu kueri. Jangan memeriksa keberadaan ID secara global.
        $row = $this->records($guru)->where('meetings.id', $meeting)->where('r.student_id', $student)
            ->select('meetings.version', 'a.status')->first();
        if ($row === null) {
            return $this->reject($request, 404, 'Catatan untuk pratinjau tidak tersedia.');
        }
        if ($version !== (int) $row->version) {
            return $this->reject($request, 409, 'Absensi telah berubah. Muat ulang pratinjau.');
        }
        if (!in_array($row->status, self::NON_PRESENT, true)) {
            return $this->reject($request, 404, 'Catatan untuk pratinjau tidak tersedia.');
        }
        if (!in_array($body['confirmed'] ?? null, [1, '1'], true)) {
            return $this->reject($request, 422, 'Konfirmasi peninjauan diperlukan.');
        }

        // Konfirmasi guru bukan verifikasi wali, persetujuan wali, atau izin sekolah (T045).
        // Tidak ada jalur kirim, bahkan untuk payload yang valid (T047 tidak aktif).
        return $this->reject($request, 501, self::DISABLED);
    }

    private function teacher(Request $request): User
    {
        $guru = $request->user('web');
        abort_unless($guru instanceof User, 401, 'Silakan masuk ke portal guru.');
        abort_unless($guru->can('manage-attendance'), 403, 'Akun ini tidak memiliki izin absensi.');

        return $guru;
    }

    private function records(User $guru): Builder
    {
        return $this->scope->meetings($guru)->where('meetings.recorded', true)->where('meetings.version', '>', 0)
            ->join('meeting_rosters as r', 'r.meeting_id', '=', 'meetings.id')
            ->join('attendance_records as a', static fn (JoinClause $join) => $join
                ->on('a.meeting_id', '=', 'r.meeting_id')->on('a.student_id', '=', 'r.student_id'));
    }

    private function number(mixed $value, int $min): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]);

        return $n !== false && (string) $n === (string) $value ? $n : null;
    }

    private function reject(Request $request, int $status, string $message): Response|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message], $status, self::PRIVATE_HEADERS)
            : response($message, $status, self::PRIVATE_HEADERS + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}