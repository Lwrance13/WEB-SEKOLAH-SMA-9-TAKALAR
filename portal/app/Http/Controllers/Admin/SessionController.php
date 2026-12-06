<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SessionController
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validator = Validator::make($request->only('email', 'password'), [
            'email' => ['bail', 'required', 'string', 'max:254', 'email:filter'],
            'password' => ['bail', 'required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email tidak valid.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 254 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Format kata sandi tidak valid.',
        ]);

        if ($validator->passes()) {
            $credentials = $validator->validated();
            $credentials['email'] = Str::lower($credentials['email']);
            $password = $credentials['password'];

            // Batas byte mengikuti operator:create. Guard sesi memutar ID dan token CSRF saat login berhasil.
            if (strlen($password) <= 72 && !str_contains($password, "\0") && Auth::guard('web')->attemptWhen(
                $credentials, static fn (User $user): bool => $user->adminHomeRoute() !== null
            )) {
                return to_route($request->user()->adminHomeRoute() ?? 'public.home');
            }

            $validator->errors()->add('email', 'Email atau kata sandi tidak sesuai.');
        }

        $errors = $validator->errors();
        if ($request->expectsJson()) {
            return response()->json(['message' => $errors->first(), 'errors' => $errors->toArray()], 422);
        }

        $email = $request->input('email');

        return to_route('admin.login')->withErrors($errors)
            ->withInput(is_string($email) && strlen($email) <= 254 ? ['email' => $email] : []);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('admin.login')->with('success', 'Anda sudah keluar dari panel operator.');
    }
}