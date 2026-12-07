<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AdmissionReviewController;
use App\Http\Controllers\Admin\PublicationController;
use App\Http\Controllers\Admin\SchoolDataController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PublicSearchController;
use App\Http\Controllers\Teacher\AttendanceController;
use App\Http\Controllers\Teacher\NotificationController;
use App\Http\Controllers\Teacher\ReportController;
use App\Http\Controllers\Teacher\ReportExportController;
use App\Http\Controllers\Teacher\ScheduleController;
use App\Http\Controllers\Teacher\SessionController as TeacherSessionController;
use App\Http\Controllers\Teacher\TeacherDashboardController;
use App\Http\Middleware\InternalAdmissions;
use Illuminate\Support\Facades\Route;

// Seluruh rute di file ini mendapat grup middleware web dari bootstrap/app.php.
Route::name('public.')->group(function () {
	Route::get('/', HomeController::class)->name('home');
	Route::get('/cari', PublicSearchController::class)->name('cari');
	Route::view('/profil', 'public.profile')->name('profil');
	Route::view('/kontak', 'public.contact')->name('kontak');
	Route::view('/penerimaan', 'public.admissions')->name('penerimaan');
	Route::prefix('penerimaan')->name('penerimaan.')->middleware(InternalAdmissions::class)->group(function () {
		Route::view('daftar', 'public.admissions.form')->name('form');
		Route::post('daftar', [AdmissionController::class, 'store'])->middleware('throttle:6,1,admission-form')->name('store');
		Route::get('bukti', [AdmissionController::class, 'receipt'])->name('receipt');
		Route::view('status', 'public.admissions.status')->name('status');
		Route::post('status', [AdmissionController::class, 'lookup'])->middleware('throttle:10,1,admission-status')->name('lookup');
	});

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
	Route::prefix('pendaftaran')->name('pendaftaran.')->middleware([InternalAdmissions::class, 'auth:web', 'auth.session', 'can:manage-school-data'])->group(function () {
		Route::get('/', [AdmissionReviewController::class, 'index'])->name('index');
		Route::get('{id}', [AdmissionReviewController::class, 'show'])->whereNumber('id')->name('show');
		Route::patch('{id}', [AdmissionReviewController::class, 'decide'])->whereNumber('id')->name('decide');
	});

	Route::prefix('publikasi')->name('publikasi.')->middleware(['auth:web', 'auth.session', 'can:manage-publications'])->group(function () {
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

	Route::prefix('situs')->name('situs.')->middleware(['auth:web', 'auth.session', 'can:manage-publications'])->group(function () {
		Route::get('/', [SiteSettingsController::class, 'edit'])->name('edit');
		Route::put('/', [SiteSettingsController::class, 'update'])->name('update');
	});

	Route::prefix('akun')->name('akun.')->middleware(['auth:web', 'auth.session', 'can:manage-school-data'])->group(function () {
		Route::get('/', [AccountController::class, 'index'])->name('index');
		Route::get('buat', [AccountController::class, 'create'])->name('create');
		Route::post('/', [AccountController::class, 'store'])->name('store');
		Route::get('{id}/sandi', [AccountController::class, 'editPassword'])->whereNumber('id')->name('password');
		Route::patch('{id}/sandi', [AccountController::class, 'updatePassword'])->whereNumber('id')->name('password.update');
		Route::get('{id}/ubah', [AccountController::class, 'edit'])->whereNumber('id')->name('edit');
		Route::patch('{id}', [AccountController::class, 'update'])->whereNumber('id')->name('update');
		Route::delete('{id}', [AccountController::class, 'destroy'])->whereNumber('id')->name('destroy');
	});

	Route::prefix('kelas')->name('kelas.')->middleware(['auth:web', 'auth.session', 'can:manage-school-data'])->group(function () {
		Route::get('/', [SchoolDataController::class, 'index'])->name('index');
		Route::post('/', [SchoolDataController::class, 'storeClass'])->name('store');
		Route::get('mapel', [SchoolDataController::class, 'subjects'])->name('subjects');
		Route::post('mapel', [SchoolDataController::class, 'storeSubject'])->name('subjects.store');
		Route::patch('mapel/{id}', [SchoolDataController::class, 'toggleSubject'])->whereNumber('id')->name('subjects.toggle');
		Route::put('mapel/{id}', [SchoolDataController::class, 'updateSubject'])->whereNumber('id')->name('subjects.update');
		Route::delete('mapel/{id}', [SchoolDataController::class, 'destroySubject'])->whereNumber('id')->name('subjects.destroy');
		Route::get('impor', [SchoolDataController::class, 'importForm'])->name('import');
		Route::post('impor', [SchoolDataController::class, 'import'])->middleware('throttle:20,1')->name('import.store');
		Route::get('impor/templat', [SchoolDataController::class, 'template'])->name('template');
		Route::get('impor/ekspor', [SchoolDataController::class, 'export'])->name('export');
		Route::get('{id}', [SchoolDataController::class, 'show'])->whereNumber('id')->name('show');
		Route::patch('{id}', [SchoolDataController::class, 'updateClass'])->whereNumber('id')->name('update');
		Route::delete('{id}', [SchoolDataController::class, 'destroyClass'])->whereNumber('id')->name('destroy');
		Route::post('{id}/siswa', [SchoolDataController::class, 'addStudent'])->whereNumber('id')->name('students.store');
		Route::get('{id}/siswa/{membership}', [SchoolDataController::class, 'editStudent'])->whereNumber(['id', 'membership'])->name('students.edit');
		Route::patch('{id}/siswa/{membership}', [SchoolDataController::class, 'updateStudent'])->whereNumber(['id', 'membership'])->name('students.update');
		Route::delete('{id}/siswa/{membership}/hapus', [SchoolDataController::class, 'destroyStudent'])->whereNumber(['id', 'membership'])->name('students.purge');
		Route::delete('{id}/siswa/{membership}', [SchoolDataController::class, 'removeStudent'])->whereNumber(['id', 'membership'])->name('students.destroy');
		Route::post('{id}/guru', [SchoolDataController::class, 'assignTeacher'])->whereNumber('id')->name('teachers.store');
		Route::delete('{id}/guru/{assignment}', [SchoolDataController::class, 'endAssignment'])->whereNumber(['id', 'assignment'])->name('teachers.destroy');
	});
});

Route::view('lupa-kata-sandi', 'auth.forgot-password')->name('password.help');

Route::prefix('guru')->name('teacher.')->group(function () {
	Route::middleware('guest:web')->group(function () {
		Route::get('login', [TeacherSessionController::class, 'create'])->name('login');
		Route::post('login', [TeacherSessionController::class, 'store'])->middleware('throttle:teacher-login')->name('login.store');
	});
	Route::post('logout', [TeacherSessionController::class, 'destroy'])->middleware('auth:web')->name('logout');

	Route::middleware(['auth:web', 'auth.session', 'can:manage-attendance', 'cache.headers:private;no_store'])->group(function () {
		Route::get('/', [TeacherDashboardController::class, 'index'])->name('dashboard');
		Route::get('jadwal/tambah', [ScheduleController::class, 'create'])->name('schedule.create');
		Route::post('jadwal', [ScheduleController::class, 'store'])->name('schedule.store');
		Route::get('kelas', [TeacherDashboardController::class, 'classes'])->name('classes');
		Route::get('pertemuan/{id}/absensi', [AttendanceController::class, 'show'])->whereNumber('id')->name('attendance');
		Route::put('pertemuan/{id}/absensi', [AttendanceController::class, 'save'])->whereNumber('id')->name('attendance.save');
		Route::get('rekap', [ReportController::class, 'index'])->name('report');
		Route::get('rekap/ekspor/{format}', ReportExportController::class)->whereIn('format', ['xlsx', 'pdf'])->name('export');
		Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications');
		Route::post('notifikasi', [NotificationController::class, 'send'])->name('notifications.send');
	});
});