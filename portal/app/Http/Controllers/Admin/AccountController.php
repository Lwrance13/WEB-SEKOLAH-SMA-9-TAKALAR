<?php

namespace App\Http\Controllers\Admin;

use App\Attendance\SchoolRoster;
use App\Http\Requests\ResetAccountPasswordRequest;
use App\Http\Requests\StoreAccountRequest;
use App\Models\User;
use DomainException;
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
use Illuminate\Validation\Rule;

class AccountController
{
    public function index(Request $request): Response
    {
        $daftar = User::query()
            ->select(['id', 'name', 'email', 'is_operator', 'created_at'])
            ->selectSub(DB::table('user_permissions')->selectRaw('count(*)')
                ->whereColumn('user_permissions.user_id', 'users.id')
                ->where('permission', User::SCHOOL_DATA), 'is_setup')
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

                foreach (['teacher' => 'manage-attendance', 'setup' => User::SCHOOL_DATA] as $role => $permission) {
                    if (in_array($role, $roles, true)) {
                        DB::table('user_permissions')->insert([
                            'user_id' => $user->id, 'permission' => $permission,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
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

    public function edit(Request $request, string $id): Response
    {
        $account = User::findOrFail($id);
        $isTeacher = DB::table('user_permissions')->where('user_id', $account->id)->where('permission', 'manage-attendance')->exists();
        $isSetup = $account->can(User::SCHOOL_DATA);
        $history = $this->historyLabel($account->id);

        return $this->page($request, 'admin.accounts.edit', compact('account', 'isTeacher', 'isSetup', 'history'));
    }

    public function update(Request $request, string $id, SchoolRoster $roster): RedirectResponse
    {
        $account = User::findOrFail($id);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:filter', Rule::unique('users', 'email')->ignore($account->id)],
            'roles' => ['bail', 'required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::in(StoreAccountRequest::ROLES)],
        ], (new StoreAccountRequest())->messages());
        $operator = in_array('operator', $data['roles'], true);
        $teacher = in_array('teacher', $data['roles'], true);
        $setup = in_array('setup', $data['roles'], true);

        try {
            $ended = DB::transaction(function () use ($account, $data, $operator, $teacher, $setup, $request, $roster): int {
                $this->lockSetupPermission($request->user());
                $account = User::query()->lockForUpdate()->findOrFail($account->id);
                $setupPermission = DB::table('user_permissions')->where('user_id', $account->id)->where('permission', User::SCHOOL_DATA);
                if ($account->is($request->user()) && (! $setup || ($operator && ! $account->is_operator)
                    || ($teacher && ! $account->can('manage-attendance')))) {
                    throw new DomainException('Anda tidak bisa mencabut izin penyiapan atau menambah peran pada akun sendiri.');
                }
                if (! $setup) {
                    $setupPermission->delete();
                } elseif (! $setupPermission->exists()) {
                    DB::table('user_permissions')->insert(['user_id' => $account->id, 'permission' => User::SCHOOL_DATA, 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($account->is_operator && ! $operator) {
                    $this->guardOperatorRemoval($account, $request->user(), 'mencabut peran Operator');
                }
                $account->name = trim($data['name']);
                $account->email = $data['email'];
                $account->is_operator = $operator;
                $account->saveOrFail();

                $hasTeacher = DB::table('user_permissions')->where('user_id', $account->id)->where('permission', 'manage-attendance');
                if ($teacher && ! $hasTeacher->exists()) {
                    DB::table('user_permissions')->insert(['user_id' => $account->id, 'permission' => 'manage-attendance', 'created_at' => now(), 'updated_at' => now()]);
                }
                if (! $teacher && $hasTeacher->exists()) {
                    $hasTeacher->delete();

                    return $roster->endTeacherAssignments($account->id);
                }

                return 0;
            }, 3);
        } catch (DomainException $e) {
            return to_route('admin.akun.edit', $id)->with('error', $e->getMessage())->withInput();
        } catch (QueryException $error) {
            Log::error('Akun gagal diubah.', ['sqlstate' => $error->getCode()]);

            return to_route('admin.akun.edit', $id)->with('error', 'Perubahan belum disimpan. Silakan coba lagi.')->withInput();
        }

        return to_route('admin.akun.index')->with('success', "Akun {$data['email']} disimpan."
            .($ended > 0 ? " Peran Guru dicabut dan {$ended} penugasan kelas diakhiri." : ''));
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $account = User::findOrFail($id);
        try {
            DB::transaction(function () use ($account, $request): void {
                $this->lockSetupPermission($request->user());
                $account = User::query()->lockForUpdate()->findOrFail($account->id);
                $this->guardOperatorRemoval($account, $request->user(), 'menghapus akun');
                if (($history = $this->historyLabel($account->id)) !== null) {
                    throw new DomainException("Akun ini sudah punya {$history} sehingga tidak bisa dihapus. Cabut perannya atau ganti kata sandinya agar tidak bisa dipakai masuk.");
                }
                DB::table('teaching_assignments')->where('user_id', $account->id)->delete();
                DB::table('user_permissions')->where('user_id', $account->id)->delete();
                $account->delete();
            }, 3);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (QueryException $error) {
            Log::error('Akun gagal dihapus.', ['sqlstate' => $error->getCode()]);

            return back()->with('error', 'Akun belum dihapus. Silakan coba lagi.');
        }

        return to_route('admin.akun.index')->with('success', "Akun {$account->email} dihapus.");
    }

    /** Pertahankan setidaknya izin pelaku sampai transaksi selesai, termasuk saat dua petugas saling mencabut izin. */
    private function lockSetupPermission(User $actor): void
    {
        $permission = DB::table('user_permissions')->where('user_id', $actor->id)->where('permission', User::SCHOOL_DATA)
            ->lockForUpdate()->first();
        abort_if($permission === null, 403);
    }

    private function guardOperatorRemoval(User $account, User $actor, string $action): void
    {
        if ($account->is($actor)) {
            throw new DomainException("Anda tidak bisa {$action} untuk akun Anda sendiri.");
        }
        if ($account->is_operator && User::query()->where('is_operator', true)->lockForUpdate()->count() <= 1) {
            throw new DomainException('Ini operator terakhir. Jadikan akun lain operator lebih dulu.');
        }
    }

    /** Riwayat yang membuat akun tidak boleh dihapus; null jika aman dihapus. */
    private function historyLabel(int $userId): ?string
    {
        $checks = [
            'konten Berita/Pengumuman/Agenda' => DB::table('publications')->where('author_id', $userId),
            'jadwal mengajar' => DB::table('schedules')->where('teacher_id', $userId),
            'riwayat absensi' => DB::table('attendance_records')->where('recorded_by', $userId),
            'riwayat koreksi absensi' => DB::table('attendance_corrections')->where('actor_id', $userId),
        ];
        foreach ($checks as $label => $query) {
            if ($query->exists()) {
                return $label;
            }
        }

        return null;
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
