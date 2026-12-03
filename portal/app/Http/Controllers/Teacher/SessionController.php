<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class SessionController
{
    public function create(): View
    {
        return view('teacher.login');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $email = $request->post('email');
        $password = $request->post('password');
        $validEmail = is_string($email) && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

        if ($validEmail && is_string($password) && $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0")) {
            // SessionGuard memutar ID sesi dan token CSRF hanya setelah izin akun diperiksa.
            if (Auth::guard('web')->attemptWhen(['email' => Str::lower($email), 'password' => $password],
                static fn (User $user): bool => $user->can('manage-attendance'))) {
                return to_route('teacher.dashboard');
            }
        }

        $message = 'Email atau kata sandi tidak sesuai.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'errors' => ['email' => [$message]]], 422);
        }

        return to_route('teacher.login')->withErrors(['email' => $message])
            ->withInput($validEmail ? ['email' => $email] : []);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('teacher.login')->with('success', 'Anda sudah keluar dari portal guru.');
    }
}