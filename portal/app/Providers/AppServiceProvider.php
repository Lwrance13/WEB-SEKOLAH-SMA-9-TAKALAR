<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;

class AppServiceProvider extends ServiceProvider
{
	public function boot(): void
	{
		Gate::define('manage-publications', static fn (User $user): AccessResponse => $user->is_operator === true
			? AccessResponse::allow()
			: AccessResponse::deny('Akun ini tidak memiliki izin untuk mengelola publikasi.'));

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