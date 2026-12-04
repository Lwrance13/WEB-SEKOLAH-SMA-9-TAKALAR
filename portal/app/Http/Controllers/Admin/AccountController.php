<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ResetAccountPasswordRequest;
use App\Http\Requests\StoreAccountRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AccountController
{
    public function index(Request $request): Response
    {
        $daftar = User::query()
            ->select(['id', 'name', 'email', 'is_operator', 'created_at'])
            ->selectSub(DB::table('user_permissions')->selectRaw('count(*)')
                ->whereColumn('user_permissions.user_id', 'users.id')
                ->where('permission', 'manage-attendance'), 'is_teacher')
            ->orderBy('name')->orderBy('id')
            ->paginate(20);

        return $this->page($request, 'admin.accounts.index', compact('daftar'));
    }

    public function create(Request $request): Response
    {
        return $this->page($request, 'admin.accounts.create', []);
    }

    public function store(StoreAccountRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $roles = $data['roles'];

        try {
            $user = DB::transaction(static function () use ($data, $roles): User {
                $user = new User([
                    'name' => trim($data['name']),
                    'email' => $data['email'],
                    // Hash eksplisit, termasuk bila masukan kebetulan menyerupai hash yang valid.
                    'password' => Hash::make($data['password']),
                ]);
                $user->is_operator = in_array('operator', $roles, true);
                $user->saveOrFail();

                if (in_array('teacher', $roles, true)) {
                    DB::table('user_permissions')->insert([
                        'user_id' => $user->id, 'permission' => 'manage-attendance',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $this->failed($request, 'Email ini sudah dipakai akun lain.', 409);
        } catch (QueryException $error) {
            Log::error('Akun gagal dibuat.', ['sqlstate' => $error->getCode()]);

            return $this->failed($request, 'Akun belum dibuat. Silakan coba lagi.', 503);
        }

        $message = "Akun {$user->email} dibuat.";

        return $request->expectsJson() ? response()->json(['message' => $message, 'id' => $user->id], 201)
            : to_route('admin.akun.index')->with('success', $message);
    }

    public function editPassword(Request $request, string $id): Response
    {
        return $this->page($request, 'admin.accounts.password', ['account' => User::findOrFail($id)]);
    }

    public function updatePassword(ResetAccountPasswordRequest $request, string $id): RedirectResponse|JsonResponse
    {
        $password = $request->validated('password');
        try {
            $account = DB::transaction(static function () use ($id, $password): User {
                $account = User::query()->lockForUpdate()->findOrFail($id);
                $account->password = Hash::make($password);
                // Token "ingat saya" lama tidak berlaku lagi; sesi lain keluar lewat middleware auth.session.
                $account->setRememberToken(Str::random(60));
                $account->saveOrFail();

                return $account;
            }, 3);
        } catch (QueryException $error) {
            Log::error('Sandi akun gagal diatur ulang.', ['sqlstate' => $error->getCode()]);
            $message = 'Kata sandi belum diubah. Silakan coba lagi.';

            return $request->expectsJson() ? response()->json(['message' => $message], 503)
                : to_route('admin.akun.password', $id)->with('error', $message);
        }

        if ($account->is($request->user())) {
            // Pertahankan sesi operator yang sedang mengubah sandinya sendiri.
            Auth::guard('web')->setUser($account);
        }

        $message = "Kata sandi {$account->email} diperbarui.";

        return $request->expectsJson() ? response()->json(['message' => $message])
            : to_route('admin.akun.index')->with('success', $message);
    }

    private function failed(StoreAccountRequest $request, string $message, int $status): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $message], $status)
            : to_route('admin.akun.create')->with('error', $message)->withInput($request->safeOldInput());
    }

    private function page(Request $request, string $view, array $data): Response
    {
        $data['operator'] = $request->user();

        return response()->view($view, $data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
