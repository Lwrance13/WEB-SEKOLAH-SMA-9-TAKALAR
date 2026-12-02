<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\RecordAttendance;
use App\Attendance\ScheduleDefinition;
use App\Attendance\TeacherScope;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;

final class AttendanceController
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store'];

    public function __construct(private readonly TeacherScope $scope, private readonly RecordAttendance $record) {}

    public function show(Request $request, string $id): Response
    {
        $id = $this->meetingId($id);
        $teacher = $request->user('web');
        $data = DB::transaction(function () use ($teacher, $id): array {
            // Ambil kunci sebelum membaca versi. Penulis menunggu sampai riwayat selesai dibaca,
            // juga pada READ COMMITTED; dua pembaca tetap bisa membuka pertemuan bersamaan.
            $meeting = $this->scope->meetings($teacher)->where('meetings.id', $id)->sharedLock()->first();
            abort_if($meeting === null, 404, 'Pertemuan tidak tersedia.');
            $meeting = $this->scope->presentMeeting($meeting);
            $meeting = (object) Arr::only((array) $meeting, ['id', 'class_id', 'class_name', 'subject', 'date', 'start', 'end', 'period', 'recorded', 'version']);
            $guru = (object) $teacher->only(['id', 'name', 'email']);
            $students = DB::table('meeting_rosters as r')->join('students as s', 's.id', '=', 'r.student_id')
                ->where('r.meeting_id', $id)->orderBy('s.name')->orderBy('s.id')->get(['s.id', 's.name']);
            $records = DB::table('attendance_records')->where('meeting_id', $id)
                ->get(['student_id', 'status', 'note'])->keyBy('student_id');
            $labels = config('attendance.statuses');
            $history = DB::table('attendance_corrections as a')->join('users as u', 'u.id', '=', 'a.actor_id')
                ->join('students as s', 's.id', '=', 'a.student_id')->where('a.meeting_id', $id)
                ->orderByDesc('a.version')->orderBy('s.name')->orderBy('s.id')
                ->get(['u.name as actor', 's.name as student', 'a.created_at', 'a.old_status', 'a.new_status', 'a.reason'])
                ->map(static function (object $row) use ($labels): object {
                    $new = $labels[$row->new_status];
                    $change = match (true) {
                        $row->old_status === null => 'Pencatatan awal: '.$new,
                        $row->old_status === $row->new_status => 'Catatan diperbarui; status tetap '.$new,
                        default => $labels[$row->old_status].' → '.$new,
                    };

                    return (object) ['actor' => $row->actor,
                        'at' => Carbon::parse($row->created_at, config('app.timezone'))->setTimezone(ScheduleDefinition::TIMEZONE),
                        'description' => $row->student.' — '.$change.'.'.($row->reason !== null ? ' Alasan: '.$row->reason : '')];
                });

            return compact('guru', 'meeting', 'students', 'records', 'history');
        });

        // Old input bersifat global di sesi. Jangan menempelkan draf gagal pada
        // pertemuan lain atau memasangkannya dengan versi baru setelah tab lain menyimpan.
        if ($request->session()->get('attendance.form') !== [$id, $data['meeting']->version]) {
            $request->session()->forget(['_old_input.attendance', '_old_input.reason']);
        }

        return response()->view('teacher.attendance', $data, 200, self::PRIVATE_HEADERS);
    }

    public function save(Request $request, string $id): RedirectResponse|JsonResponse|Response
    {
        $id = $this->meetingId($id);
        $form = ($request->isJson() ? $request->json() : $request->request)->all(); // Tanpa query string.
        try {
            $result = $this->record->handle($request->user('web'), $id, $form, $this->ambiguousForm($request));
        } catch (QueryException) {
            // QueryException dapat berisi binding catatan siswa. Jangan cetak atau log isinya.
            $message = 'Absensi belum disimpan. Silakan coba lagi.';

            return $request->expectsJson() ? response()->json(['message' => $message], 503, self::PRIVATE_HEADERS)
                : to_route('teacher.attendance', $id)->with('error', $message);
        }

        if (!$result['ok']) {
            $errors = new MessageBag($result['errors']);
            $conflict = $result['category'] === 'conflict';
            if ($request->expectsJson()) {
                return response()->json(['message' => $errors->first(), 'errors' => $errors], $conflict ? 409 : 422, self::PRIVATE_HEADERS);
            }
            if ($conflict) {
                // Jangan tampilkan kembali isian lama dengan nomor versi baru.
                $link = e(route('teacher.attendance', $id));

                return response('<!doctype html><html lang="id"><meta charset="utf-8"><title>Konflik absensi</title>'
                    .'<main><h1>Absensi telah berubah</h1><p>'.e($errors->first()).'</p><a href="'.$link.'">Muat ulang pertemuan</a></main></html>',
                    409, self::PRIVATE_HEADERS);
            }
            $response = to_route('teacher.attendance', $id)->withErrors($errors);
            if (isset($result['ids'])) {
                $response->withInput($this->oldInput($form, $result['ids'], $result['recorded']))
                    ->with('attendance.form', [$id, $result['version']]);
            }

            return $response;
        }

        $message = $result['changed'] ? 'Absensi tersimpan.' : 'Tidak ada perubahan absensi.';

        return $request->expectsJson() ? response()->json(['message' => $message, 'version' => $result['version']], 200, self::PRIVATE_HEADERS)
            : to_route('teacher.attendance', $id)->with('success', $message);
    }

    private function meetingId(string $id): int
    {
        $number = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($number === false || (string) $number !== $id, 404);

        return $number;
    }

    private function ambiguousForm(Request $request): bool
    {
        if ($request->isJson()) {
            return $this->ambiguousJson($request->getContent());
        }
        $type = strtolower(trim(explode(';', (string) $request->header('Content-Type'), 2)[0]));
        if ($type !== 'application/x-www-form-urlencoded') {
            return true; // Misalnya multipart: PHP dapat membuang kunci ganda beserta body mentahnya.
        }
        if ($request->getContent() === '') {
            return (int) $request->header('Content-Length') > 0;
        }
        // PHP menimpa nama kolom yang sama sebelum Laravel menerima form. Periksa
        // nama saja; jangan dekode atau log nilai, dan tolak juga input terpotong.
        $limit = (int) ini_get('max_input_vars');
        $split = '/['.preg_quote(ini_get('arg_separator.input') ?: '&', '/').']/';
        $pairs = preg_split($split, $request->getContent(), $limit > 0 ? $limit + 1 : -1, PREG_SPLIT_NO_EMPTY);
        if ($limit > 0 && count($pairs) > $limit) {
            return true;
        }
        $seen = [];
        foreach ($pairs as $pair) {
            $name = urldecode(substr($pair, 0, strcspn($pair, '=')));
            if (isset($seen[$name]) || str_contains($name, "\0") || $name !== ltrim($name, ' ')) {
                return true;
            }
            if (preg_match('/\A(?:attendance|version|reason)(?:\[|\z)/', $name)
                && !preg_match('/\A(?:version|reason|attendance\[[0-9]+\]\[(?:status|note|student_id)\])\z/', $name)) {
                return true;
            }
            $seen[$name] = true;
        }

        return false;
    }

    private function ambiguousJson(string $raw): bool
    {
        // Parser asli memeriksa tata bahasa/UTF-8 dan menyamakan escape pada nama kunci.
        // Pertahankan beda objek vs list; yang dihitung hanya anggota objek, bukan indeks list.
        $decoded = json_decode($raw);
        if (!$decoded instanceof \stdClass) {
            return true;
        }

        // Pada JSON valid, setiap ':' di luar string adalah tepat satu anggota objek.
        // Bila decoder menimpa nama ganda, setidaknya satu anggota tersebut hilang.
        $members = 0;
        $quoted = false;
        for ($i = 0, $length = strlen($raw); $i < $length; ++$i) {
            $byte = $raw[$i];
            if ($quoted && $byte === '\\') {
                ++$i; // Lewati byte yang di-escape, termasuk kutip atau backslash.
            } elseif ($byte === '"') {
                $quoted = !$quoted;
            } elseif (!$quoted && $byte === ':') {
                ++$members;
            }
        }

        return $members !== $this->jsonMemberCount($decoded);
    }

    private function jsonMemberCount(array|\stdClass $node): int
    {
        $count = $node instanceof \stdClass ? count((array) $node) : 0;
        foreach ($node as $value) {
            if (is_array($value) || $value instanceof \stdClass) {
                $count += $this->jsonMemberCount($value);
            }
        }

        return $count;
    }

    private function oldInput(array $form, array $ids, bool $recorded): array
    {
        $safe = [];
        $rows = $form['attendance'] ?? null;
        $allowed = array_fill_keys($ids, true);
        if (is_array($rows)) {
            $list = array_is_list($rows) && isset($rows[0]) && is_array($rows[0]) && array_key_exists('student_id', $rows[0]);
            foreach ($rows as $key => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = $list ? ($row['student_id'] ?? null) : $key;
                if ((!is_string($id) && !is_int($id)) || !isset($allowed[$id])) {
                    continue;
                }
                foreach (['status' => 7, 'note' => 250] as $field => $limit) {
                    if (array_key_exists($field, $row)) {
                        $safe['attendance'][$id][$field] = $this->safeText($row[$field], $limit);
                    }
                }
            }
        }
        if ($recorded && array_key_exists('reason', $form)) {
            $safe['reason'] = $this->safeText($form['reason'], 500);
        }

        return $safe;
    }

    private function safeText(mixed $value, int $limit): string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $limit ? $value : '';
    }
}