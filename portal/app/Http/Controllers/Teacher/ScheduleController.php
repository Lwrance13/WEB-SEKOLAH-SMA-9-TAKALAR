<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\CreateSchedule;
use App\Attendance\InvalidSchedule;
use App\Attendance\TeacherScope;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;

final class ScheduleController
{
    public function create(Request $request, TeacherScope $scope): Response
    {
        $guru = $request->user();
        $classes = $scope->classes($guru);
        $subjects = DB::table('subjects')->where('is_active', true)->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return response()->view('teacher.schedule', compact('guru', 'classes', 'subjects'), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, CreateSchedule $create): RedirectResponse|JsonResponse
    {
        // Hanya payload POST: parameter query tidak melengkapi isian yang hilang.
        $input = ($request->isJson() ? $request->json() : $request->request)->all();
        try {
            $id = $create->handle($request->user(), $input);
        } catch (InvalidSchedule $invalid) {
            $errors = new MessageBag($invalid->errors);
            return $request->expectsJson() ? response()->json(['message' => $errors->first(), 'errors' => $errors], 422)
                : to_route('teacher.schedule.create')->withErrors($errors)->withInput($this->oldInput($input));
        } catch (QueryException $error) {
            Log::error('Jadwal gagal disimpan.', ['sqlstate' => $error->getCode()]);
            $message = 'Jadwal belum disimpan. Silakan coba lagi.';
            return $request->expectsJson() ? response()->json(['message' => $message], 503)
                : to_route('teacher.schedule.create')->with('error', $message)->withInput($this->oldInput($input));
        }

        return $request->expectsJson() ? response()->json(['schedule_id' => $id], 201)
            : to_route('teacher.dashboard')->with('success', 'Jadwal dan pertemuan berhasil disimpan.');
    }

    private function oldInput(array $input): array
    {
        $fields = ['class_id', 'subject_id', 'kind', 'start_time', 'end_time', 'period'];
        $fields = array_merge($fields, match ($input['kind'] ?? null) {
            'once' => ['date'], 'weekly' => ['weekday', 'start_date', 'end_date'], default => [],
        });
        return array_filter(array_intersect_key($input, array_flip($fields)),
            static fn ($value) => is_int($value) || (is_string($value) && strlen($value) <= 256));
    }
}