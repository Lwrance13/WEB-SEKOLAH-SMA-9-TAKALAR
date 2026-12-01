<?php

use Illuminate\Support\Carbon;

$today = Carbon::today('Asia/Makassar');
$students = collect(range(1, 10))->map(fn ($id) => (object) [
    'id' => $id,
    'name' => '[DEMO] Siswa '.str_pad((string) $id, 2, '0', STR_PAD_LEFT),
    'class_id' => $id <= 6 ? 1 : 2,
]);
$classes = collect([
    (object) ['id' => 1, 'name' => 'X-1', 'subject' => 'Matematika'],
    (object) ['id' => 2, 'name' => 'XI-2', 'subject' => 'Informatika'],
]);
$subjects = collect([
    (object) ['id' => 1, 'name' => 'Matematika'],
    (object) ['id' => 2, 'name' => 'Informatika'],
    (object) ['id' => 3, 'name' => 'Bahasa Indonesia'],
]);
$meetings = collect([
    [1, 1, 0, '07:30', '09:00', '1-2', false],
    [2, 1, -1, '07:30', '09:00', '1-2', true],
    [3, 2, 0, '09:15', '10:45', '3-4', true],
    [4, 1, 1, '07:30', '09:00', '1-2', false],
    [5, 1, -1, '13:00', '13:45', '7', true],
])->map(function ($row) use ($today, $classes) {
    [$id, $classId, $days, $start, $end, $period, $recorded] = $row;
    return (object) [
        'id' => $id, 'class_id' => $classId, 'class_name' => $classes->firstWhere('id', $classId)->name,
        'subject' => $classes->firstWhere('id', $classId)->subject,
        'date' => $today->copy()->addDays($days), 'start' => $start, 'end' => $end, 'period' => $period,
        'recorded' => $recorded, 'version' => $recorded ? 1 : 0,
    ];
});
$records = collect();
foreach ($meetings->where('recorded', true) as $meeting) {
    foreach ($students->where('class_id', $meeting->class_id) as $student) {
        $status = match ($student->id) {
            2 => 'sick', 3 => 'excused', 4, 9 => 'absent', default => 'present',
        };
        $records->push((object) [
            'meeting_id' => $meeting->id, 'student_id' => $student->id, 'status' => $status,
            'note' => $status === 'excused' ? '[DEMO] Izin telah dikonfirmasi wali.' : '',
        ]);
    }
}

return compact('students', 'classes', 'subjects', 'meetings', 'records');
