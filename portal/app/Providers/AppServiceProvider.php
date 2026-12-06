<?php

namespace App\Providers;

use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;

class AppServiceProvider extends ServiceProvider
{
	public function boot(): void
	{
		SiteSettings::apply();

		Gate::define('manage-publications', static fn (User $user): AccessResponse => $user->is_operator === true
			? AccessResponse::allow()
			: AccessResponse::deny('Akun ini tidak memiliki izin untuk mengelola publikasi.'));
		Gate::define(User::SCHOOL_DATA, static fn (User $user): bool => DB::table('user_permissions')
			->where('user_id', $user->getKey())->where('permission', User::SCHOOL_DATA)->exists());
		Gate::define('manage-attendance', static fn (User $user): AccessResponse => DB::table('user_permissions')
			->where('user_id', $user->getKey())->where('permission', 'manage-attendance')->exists()
			? AccessResponse::allow()
			: AccessResponse::deny('Akun ini tidak memiliki izin absensi.'));

		RateLimiter::for('teacher-login', static fn (Request $request) => Limit::perMinute(6)
			->by((string) $request->ip())
			->response(static function (Request $request, array $headers) {
				$message = 'Terlalu banyak percobaan masuk. Coba lagi dalam '.$headers['Retry-After'].' detik.';
				return $request->expectsJson() ? response()->json(['message' => $message], 429, $headers)
					: response()->view('teacher.login', ['errors' => (new ViewErrorBag)->put('default', new MessageBag(['email' => [$message]]))], 429, $headers);
			}));

		RateLimiter::for('admin-login', static fn (Request $request) => Limit::perMinute(6)
			->by((string) $request->ip())
			->response(static function (Request $request, array $headers) {
				$message = 'Terlalu banyak percobaan masuk. Coba lagi dalam '.$headers['Retry-After'].' detik.';
				if ($request->expectsJson()) {
					return response()->json(['message' => $message], 429, $headers);
				}

				$errors = (new ViewErrorBag)->put('default', new MessageBag(['email' => [$message]]));

				return response()->view('admin.login', ['errors' => $errors], 429, $headers);
			}));
	}
}