<?php

use App\Http\Controllers\Admin\PublicationController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\FeatureUnavailableController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NewsController;
use Illuminate\Support\Facades\Route;

// Seluruh rute di file ini mendapat grup middleware web dari bootstrap/app.php.
Route::name('public.')->group(function () {
	Route::get('/', HomeController::class)->name('home');
	Route::view('/profil', 'public.profile')->name('profil');
	Route::view('/kontak', 'public.contact')->name('kontak');
	Route::view('/penerimaan', 'public.admissions')->name('penerimaan');

	Route::get('/pengumuman', [AnnouncementController::class, 'index'])->name('pengumuman');
	Route::get('/pengumuman/{slug}', [AnnouncementController::class, 'show'])->name('pengumuman.show');
	Route::get('/berita', [NewsController::class, 'index'])->name('berita');
	Route::get('/berita/{slug}', [NewsController::class, 'show'])->name('berita.show');
	Route::get('/agenda', [AgendaController::class, 'index'])->name('agenda');
	Route::get('/agenda/{slug}', [AgendaController::class, 'show'])->name('agenda.show');
});

Route::prefix('admin')->name('admin.')->group(function () {
	Route::middleware('guest')->group(function () {
		Route::get('login', [SessionController::class, 'create'])->name('login');
		Route::post('login', [SessionController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
	});
	Route::post('logout', [SessionController::class, 'destroy'])->middleware('auth:web')->name('logout');

	Route::prefix('publikasi')->name('publikasi.')->middleware(['auth:web', 'can:manage-publications'])->group(function () {
		Route::get('/', [PublicationController::class, 'index'])->name('index');
		Route::get('buat', [PublicationController::class, 'create'])->name('create');
		Route::post('/', [PublicationController::class, 'store'])->name('store');
		Route::get('{id}/edit', [PublicationController::class, 'edit'])->whereNumber('id')->name('edit');
		Route::patch('{id}', [PublicationController::class, 'update'])->whereNumber('id')->name('update');
		Route::patch('{id}/terbitkan', [PublicationController::class, 'publish'])->whereNumber('id')->name('publish');
		Route::patch('{id}/tarik', [PublicationController::class, 'unpublish'])->whereNumber('id')->name('unpublish');
		Route::get('{id}/hapus', [PublicationController::class, 'confirmDelete'])->whereNumber('id')->name('confirm-delete');
		Route::delete('{id}', [PublicationController::class, 'destroy'])->whereNumber('id')->name('destroy');
	});
});

Route::prefix('guru')->name('teacher.')->group(function () {
	Route::middleware('guest')->group(function () {
		Route::view('login', 'teacher.login')->name('login');
		Route::post('login', FeatureUnavailableController::class)->middleware('throttle:6,1')->name('login.store');
	});
	Route::post('logout', FeatureUnavailableController::class)->middleware('auth')->name('logout');

	Route::middleware(['auth', 'can:manage-attendance'])->group(function () {
		Route::get('/', FeatureUnavailableController::class)->name('dashboard');
		Route::get('jadwal/tambah', FeatureUnavailableController::class)->name('schedule.create');
		Route::post('jadwal', FeatureUnavailableController::class)->name('schedule.store');
		Route::get('kelas', FeatureUnavailableController::class)->name('classes');
		Route::get('pertemuan/{id}/absensi', FeatureUnavailableController::class)->whereNumber('id')->name('attendance');
		Route::put('pertemuan/{id}/absensi', FeatureUnavailableController::class)->whereNumber('id')->name('attendance.save');
		Route::get('rekap', FeatureUnavailableController::class)->name('report');
		Route::get('rekap/ekspor/{format}', FeatureUnavailableController::class)->whereIn('format', ['xlsx', 'pdf'])->name('export');
		Route::get('notifikasi', FeatureUnavailableController::class)->name('notifications');
		Route::post('notifikasi', FeatureUnavailableController::class)->name('notifications.send');
	});
});