<?php

// Hanya renderer lokal untuk Blade. Tidak dipakai sebagai entry point produksi.
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Pratinjau hanya tersedia melalui server PHP lokal pada 127.0.0.1.');
}

$root = dirname(__DIR__);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$public = realpath($root.'/public');
$file = realpath($public.rawurldecode($path));
if ((str_starts_with($path, '/admin/') || str_starts_with($path, '/site/') || str_starts_with($path, '/guru/')) && $file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file)) {
    $mime = ['css' => 'text/css', 'js' => 'text/javascript', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'woff2' => 'font/woff2'];
    $extension = pathinfo($file, PATHINFO_EXTENSION);
    if (isset($mime[$extension])) {
        header('Content-Type: '.$mime[$extension]);
        readfile($file);
        return;
    }
}

require $root.'/vendor/autoload.php';

$runtime = sys_get_temp_dir().'/sman9-admin-preview-'.substr(hash('sha256', $root), 0, 12);
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
    $target = $runtime.'/'.$directory;
    if (!is_dir($target) && !mkdir($target, 0700, true) && !is_dir($target)) {
        throw new RuntimeException('Tidak dapat membuat direktori pratinjau: '.$target);
    }
}

$app = Application::configure(basePath: $root)
    ->withRouting(using: function () {
        $prepare = function (Request $request): array {
            $session = app('session')->driver();
            $session->start();
            $request->setLaravelSession($session);
            $errors = [];
            $scenario = $request->query('scenario');
            if ($scenario === 'login-error') {
                $errors = ['email' => 'Email atau kata sandi tidak sesuai. Periksa kembali lalu coba lagi.'];
                $session->flashInput(['email' => 'operator@contoh.sch.id']);
            } elseif ($scenario === 'validation') {
                $errors = ['title' => 'Judul wajib diisi.', 'event_date' => 'Tanggal kegiatan wajib diisi untuk agenda.'];
                $session->flashInput(['type' => 'event', 'title' => '', 'body' => '[DEMO] Siswa berkumpul di lapangan pukul 07.00 WITA.', 'location' => 'Lapangan sekolah']);
            } elseif ($scenario === 'success') {
                $session->flash('success', '[CONTOH PESAN] Pengumuman disimpan sebagai draf. Ini bukan hasil penyimpanan sungguhan.');
            } elseif ($scenario === 'error') {
                $session->flash('error', '[CONTOH PESAN] Perubahan belum dapat disimpan. Coba lagi setelah koneksi pulih.');
            }
            view()->share([
                'adminPreview' => true,
                'operator' => (object) ['name' => 'Operator Demo', 'email' => 'operator@contoh.sch.id'],
                'errors' => (new ViewErrorBag)->put('default', new MessageBag($errors)),
            ]);
            return require __DIR__.'/fixtures/admin.php';
        };
        $unavailable = function (Request $request) use ($prepare) {
            $prepare($request);
            return response()->view('admin.preview-unavailable', [], 501);
        };

        Route::get('/admin/login', function (Request $request) use ($prepare) {
            $prepare($request);
            return view('admin.login');
        })->name('admin.login');
        Route::post('/admin/login', $unavailable)->name('admin.login.store');
        Route::post('/admin/logout', $unavailable)->name('admin.logout');
        Route::get('/admin/publikasi', function (Request $request) use ($prepare) {
            $items = collect($prepare($request));
            $keyword = \App\Support\PublicationSearch::keyword($request);
            if ($keyword !== '') {
                $items = $items->filter(static fn ($item) => mb_stripos($item->title, $keyword) !== false
                    || mb_stripos($item->body, $keyword) !== false);
            }
            $type = $request->query('type', '');
            $status = $request->query('status', '');
            abort_unless(is_string($type) && ($type === '' || array_key_exists($type, config('admin.types'))), 422, 'Jenis konten tidak valid.');
            abort_unless(in_array($status, ['', 'draft', 'published'], true), 422, 'Status tidak valid.');
            if ($type !== '') {
                $items = $items->where('type', $type);
            }
            if ($status !== '') {
                $items = $items->where('status', $status);
            }
            if ($request->query('scenario') === 'empty') {
                $items = collect();
            }
            $items = $items->sortByDesc('updated_at')->values();
            $page = max(1, (int) $request->query('page', 1));
            $daftar = new LengthAwarePaginator($items->forPage($page, 3)->values(), $items->count(), 3, $page, ['path' => $request->url(), 'query' => $request->query()]);
            return view('admin.publications.index', ['daftar' => $daftar, 'selectedType' => $type, 'selectedStatus' => $status, 'keyword' => $keyword]);
        })->name('admin.publikasi.index');
        Route::get('/admin/publikasi/buat', function (Request $request) use ($prepare) {
            $prepare($request);
            $type = $request->query('type', 'announcement');
            abort_unless(is_string($type) && array_key_exists($type, config('admin.types')), 422, 'Jenis konten tidak valid.');
            return view('admin.publications.form', ['selectedType' => $type]);
        })->name('admin.publikasi.create');
        Route::post('/admin/publikasi', $unavailable)->name('admin.publikasi.store');
        foreach (['edit' => ['edit', 'form'], 'hapus' => ['confirm-delete', 'delete']] as $suffix => [$name, $template]) {
            Route::get('/admin/publikasi/{id}/'.$suffix, function (Request $request, string $id) use ($prepare, $template) {
                $item = collect($prepare($request))->firstWhere('id', (int) $id);
                abort_if(!$item, 404);
                return view('admin.publications.'.$template, ['item' => $item]);
            })->whereNumber('id')->name('admin.publikasi.'.$name);
        }
        Route::patch('/admin/publikasi/{id}', $unavailable)->whereNumber('id')->name('admin.publikasi.update');
        Route::delete('/admin/publikasi/{id}', $unavailable)->whereNumber('id')->name('admin.publikasi.destroy');
        Route::patch('/admin/publikasi/{id}/terbitkan', $unavailable)->whereNumber('id')->name('admin.publikasi.publish');
        Route::patch('/admin/publikasi/{id}/tarik', $unavailable)->whereNumber('id')->name('admin.publikasi.unpublish');
        require __DIR__.'/public-routes.php';
        require __DIR__.'/teacher-routes.php';
    })
    ->withExceptions()
    ->create();

$app->useBootstrapPath($runtime.'/bootstrap');
$app->useStoragePath($runtime.'/storage');
$app->useEnvironmentPath($runtime);
$app->afterBootstrapping(LoadConfiguration::class, function (Application $app) {
    $app['config']->set([
        'app.env' => 'local',
        'app.debug' => false,
        'app.locale' => 'id',
        'app.timezone' => 'Asia/Makassar',
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'session.driver' => 'array',
        'cache.default' => 'array',
        'logging.default' => 'stderr',
        'site.demo' => true,
    ]);
    date_default_timezone_set('Asia/Makassar');
});
$app->handleRequest(Request::capture());
