<?php

// Artisan menganggap public/guru sebagai direktori statis, padahal /guru adalah dashboard.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (rtrim($path, '/') === '/guru') {
    require __DIR__.'/public/index.php';
    return true;
}

// Pertahankan perilaku router bawaan, termasuk untuk CSS/JS di dalam public/guru/.
return require __DIR__.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';