<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\ScheduleDefinition;
use App\Attendance\TeacherScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

final class TeacherDashboardController
{
    public function __construct(private readonly TeacherScope $scope) {}

    public function index(Request $request): View
    {
        $filters = $request->query();
        abort_if(array_diff(array_keys($filters), ['date', 'class_id']) !== [], 422, 'Filter tidak tersedia.');
        $date = array_key_exists('date', $filters) ? $filters['date'] : Carbon::today(ScheduleDefinition::TIMEZONE)->toDateString();
        abort_unless(is_string($date) && preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]), 422, 'Tanggal tidak valid.');

        $guru = $request->user('web');
        $classes = $this->scope->classes($guru);
        $classId = $this->classFilter($filters, $classes);
        if ($classId !== '') {
            abort_unless($this->scope->allowsClassOn($guru, (int) $classId, $date), 404, 'Kelas tidak tersedia.');
        }

        $meetings = $this->scope->meetings($guru)->where('meetings.date', $date)
            ->when($classId !== '', fn (Builder $q) => $q->where('meetings.class_id', $classId))
            ->orderBy('meetings.start_time')->orderBy('meetings.id')->get()->map($this->scope->presentMeeting(...));

        return view('teacher.dashboard', compact('guru', 'classes', 'meetings', 'date', 'classId'));
    }

    public function classes(Request $request): View
    {
        $filters = $request->query();
        abort_if(array_diff(array_keys($filters), ['class_id']) !== [], 422, 'Filter tidak tersedia.');
        $guru = $request->user('web');
        $classes = $this->scope->classes($guru);
        $classId = $this->classFilter($filters, $classes);
        if ($classId !== '') {
            $classes = $classes->filter(fn (object $class) => (string) $class->id === $classId)->values();
        }
        $students = $this->scope->students($guru, $classId === '' ? null : (int) $classId);

        return view('teacher.classes', compact('guru', 'classes', 'students'));
    }

    private function classFilter(array $filters, Collection $classes): string
    {
        $value = $filters['class_id'] ?? '';
        if ($value === '') {
            return '';
        }

        abort_unless(is_string($value) && preg_match('/\A[1-9][0-9]*\z/', $value), 422, 'Kelas tidak tersedia.');
        abort_unless($classes->contains(fn (object $class) => (string) $class->id === $value), 404, 'Kelas tidak tersedia.');

        return $value;
    }
}