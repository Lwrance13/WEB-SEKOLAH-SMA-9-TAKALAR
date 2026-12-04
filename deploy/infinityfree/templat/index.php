<?php

// Titik masuk khusus InfinityFree: isi public/ ada di htdocs, aplikasi Laravel di htdocs/laravel.

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// SSL InfinityFree dapat diteruskan lewat proxy. Header ini hanya memengaruhi skema URL, bukan IP klien.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

if (is_file($maintenance = __DIR__.'/laravel/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/laravel/vendor/autoload.php';

$app = require __DIR__.'/laravel/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
