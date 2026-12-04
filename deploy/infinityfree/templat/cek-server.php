<?php

// Pemeriksaan sekali pakai. Hapus berkas ini dari htdocs setelah semua baris OK.

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');

$ok = true;
$line = static function (bool $pass, string $label) use (&$ok): void {
    $ok = $ok && $pass;
    echo ($pass ? '[OK]    ' : '[GAGAL] ').$label.PHP_EOL;
};

$line(version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP '.PHP_VERSION.' (butuh 8.2 atau lebih baru)');

foreach (['ctype', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'iconv', 'json', 'libxml', 'mbstring', 'openssl',
    'pcre', 'pdo_mysql', 'session', 'simplexml', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'] as $ext) {
    $line(extension_loaded($ext), 'Ekstensi '.$ext);
}

$app = __DIR__.'/laravel';
$line(is_file($app.'/vendor/autoload.php'), 'Folder laravel/vendor ter-upload');
$line(is_file($app.'/.env'), 'Berkas laravel/.env ada');
foreach (['storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache/data', 'storage/logs', 'storage/app/private', 'bootstrap/cache'] as $dir) {
    $probe = $app.'/'.$dir.'/.cek-'.bin2hex(random_bytes(4));
    $writable = @file_put_contents($probe, 'ok') === 2;
    if ($writable) {
        @unlink($probe);
    }
    $line($writable, 'Dapat menulis ke laravel/'.$dir);
}

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
echo PHP_EOL.'Diakses lewat HTTPS: '.($https ? 'ya' : 'tidak').PHP_EOL;
echo 'max_execution_time: '.ini_get('max_execution_time').' detik, memory_limit: '.ini_get('memory_limit').PHP_EOL;
echo PHP_EOL.($ok ? 'Semua syarat terpenuhi. HAPUS cek-server.php sekarang.' : 'Ada syarat yang gagal. Lihat baris [GAGAL] di atas.').PHP_EOL;
