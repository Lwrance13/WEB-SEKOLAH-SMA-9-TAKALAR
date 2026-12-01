<?php

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

$teacherPrepare = function (Request $request) {
    $session = app('session')->driver();
    $session->start();
    $request->setLaravelSession($session);
    $errors = [];
    if ($request->query('scenario') === 'login-error') {
        $errors['email'] = 'Email atau kata sandi tidak sesuai.';
        $session->flashInput(['email' => 'guru@example.test']);
    } elseif ($request->query('scenario') === 'validation') {
        $errors['attendance.1.status'] = 'Pilih status kehadiran siswa ini.';
        $session->flashInput(['attendance' => [1 => ['status' => '', 'note' => '[DEMO] Catatan tetap terisi.']]]);
    } elseif ($request->query('scenario') === 'schedule-error') {
        $errors['end_time'] = 'Jam selesai harus setelah jam mulai.';
        $session->flashInput([
            'class_id' => '1', 'subject_id' => '2', 'kind' => 'weekly',
            'start_time' => '09:00', 'end_time' => '08:00', 'period' => '3-4',
            'weekday' => '1', 'start_date' => Carbon::today('Asia/Makassar')->toDateString(),
            'end_date' => Carbon::today('Asia/Makassar')->addMonth()->toDateString(),
        ]);
    }
    view()->share([
        'teacherPreview' => true,
        'guru' => (object) ['name' => 'Guru Demo', 'email' => 'guru@example.test'],
        'errors' => (new ViewErrorBag)->put('default', new MessageBag($errors)),
    ]);
    $data = require __DIR__.'/fixtures/attendance.php';
    if ($request->query('scenario') === 'empty') {
        $data = array_map(fn () => collect(), $data);
    }
    return $data;
};
$teacherUnavailable = function (Request $request) use ($teacherPrepare) {
    $teacherPrepare($request);
    return response()->view('teacher.unavailable', [], 501);
};
$filterDate = function ($value, $format) {
    abort_unless(is_string($value), 422, 'Tanggal tidak valid.');
    $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
    abort_unless($date && $date->format($format) === $value, 422, 'Tanggal tidak valid.');
    return $value;
};
$filterClass = function (Request $request, $classes) {
    $classId = $request->query('class_id', '');
    abort_unless(is_string($classId) && ($classId === '' || $classes->contains(fn ($class) => (string) $class->id === $classId)), 422, 'Kelas tidak tersedia.');
    return $classId;
};

Route::get('/guru/login', function (Request $request) use ($teacherPrepare) {
    $teacherPrepare($request);
    return view('teacher.login');
})->name('teacher.login');
Route::post('/guru/login', $teacherUnavailable)->name('teacher.login.store');
Route::post('/guru/logout', $teacherUnavailable)->name('teacher.logout');
Route::get('/guru/jadwal/tambah', function (Request $request) use ($teacherPrepare) {
    $data = $teacherPrepare($request);
    return view('teacher.schedule', ['classes' => $data['classes'], 'subjects' => $data['subjects']]);
})->name('teacher.schedule.create');
Route::post('/guru/jadwal', $teacherUnavailable)->name('teacher.schedule.store');
Route::get('/guru', function (Request $request) use ($teacherPrepare, $filterDate, $filterClass) {
    $data = $teacherPrepare($request);
    $date = $filterDate($request->query('date', Carbon::today('Asia/Makassar')->toDateString()), 'Y-m-d');
    $classId = $filterClass($request, $data['classes']);
    $meetings = $data['meetings']->filter(fn ($meeting) => $meeting->date->toDateString() === $date && ($classId === '' || $meeting->class_id == $classId))->sortBy('start');
    return view('teacher.dashboard', ['classes' => $data['classes'], 'meetings' => $meetings, 'date' => $date, 'classId' => $classId]);
})->name('teacher.dashboard');
Route::get('/guru/kelas', function (Request $request) use ($teacherPrepare) {
    return view('teacher.classes', $teacherPrepare($request));
})->name('teacher.classes');
Route::get('/guru/pertemuan/{id}/absensi', function (Request $request, string $id) use ($teacherPrepare) {
    $data = $teacherPrepare($request);
    $meeting = $data['meetings']->firstWhere('id', (int) $id);
    abort_if(!$meeting, 404);
    $students = $data['students']->where('class_id', $meeting->class_id);
    $records = $data['records']->where('meeting_id', $meeting->id)->keyBy('student_id');
    $history = $meeting->recorded ? collect([(object) [
        'at' => $meeting->date->copy()->setTimeFromTimeString($meeting->end),
        'actor' => 'Guru Demo', 'description' => '[DEMO] Pencatatan awal kehadiran satu pertemuan.',
    ]]) : collect();
    return view('teacher.attendance', compact('meeting', 'students', 'records', 'history'));
})->whereNumber('id')->name('teacher.attendance');
Route::put('/guru/pertemuan/{id}/absensi', $teacherUnavailable)->whereNumber('id')->name('teacher.attendance.save');

Route::get('/guru/rekap', function (Request $request) use ($teacherPrepare, $filterDate, $filterClass) {
    $data = $teacherPrepare($request);
    $period = $request->query('period', 'day');
    abort_unless(in_array($period, ['day', 'month'], true), 422, 'Periode tidak valid.');
    $date = $filterDate($request->query('date', Carbon::today('Asia/Makassar')->toDateString()), 'Y-m-d');
    $month = $filterDate($request->query('month', Carbon::today('Asia/Makassar')->format('Y-m')), 'Y-m');
    $classId = $filterClass($request, $data['classes']);
    $filters = ['period' => $period, 'date' => $date, 'month' => $month, 'class_id' => $classId];
    $meetings = $data['meetings']->filter(fn ($meeting) => ($classId === '' || $meeting->class_id == $classId)
        && ($period === 'day' ? $meeting->date->toDateString() === $date : $meeting->date->format('Y-m') === $month));
    $rows = $data['students']->filter(fn ($student) => $classId === '' || $student->class_id == $classId)->map(function ($student) use ($data, $meetings) {
        $sessions = $meetings->where('class_id', $student->class_id);
        $entries = $data['records']->where('student_id', $student->id)->whereIn('meeting_id', $sessions->pluck('id'));
        $counts = collect(config('attendance.statuses'))->map(fn ($label, $key) => $entries->where('status', $key)->count())->all();
        return (object) ['student' => $student, 'class_name' => $data['classes']->firstWhere('id', $student->class_id)->name,
            'counts' => $counts, 'total' => $sessions->count(), 'unrecorded' => $sessions->count() - $entries->count()];
    });
    return view('teacher.report', ['classes' => $data['classes'], 'filters' => $filters, 'rows' => $rows, 'meetings' => $meetings]);
})->name('teacher.report');
Route::get('/guru/rekap/ekspor/{format}', $teacherUnavailable)->whereIn('format', ['xlsx', 'pdf'])->name('teacher.export');
Route::get('/guru/notifikasi', function (Request $request) use ($teacherPrepare) {
    $data = $teacherPrepare($request);
    $notifications = $data['records']->where('status', '!=', 'present')->map(function ($record) use ($data) {
        return (object) ['student' => $data['students']->firstWhere('id', $record->student_id),
            'meeting' => $data['meetings']->firstWhere('id', $record->meeting_id)];
    });
    return view('teacher.notifications', compact('notifications'));
})->name('teacher.notifications');
Route::post('/guru/notifikasi', $teacherUnavailable)->name('teacher.notifications.send');
