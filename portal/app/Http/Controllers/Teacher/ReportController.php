<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\TeacherReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReportController
{
    public function __construct(private readonly TeacherReport $report) {}

    public function index(Request $request): Response
    {
        $user = $request->user('web');
        abort_if($user === null, 401, 'Silakan masuk terlebih dahulu.');
        $data = $this->report->forRequest($user, $request->query());
        $data['guru'] = (object) $user->only(['id', 'name', 'email']);

        return response()->view('teacher.report', $data, 200, ['Cache-Control' => 'private, no-store']);
    }
}