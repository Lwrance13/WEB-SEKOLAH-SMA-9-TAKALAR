<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Isi situs publik yang bisa diubah operator. Disimpan sebagai JSON di storage
 * (bukan tabel) agar tidak perlu migration di InfinityFree; nilai di sini
 * menimpa bawaan config/site.php.
 */
final class SiteSettings
{
    public const TEXT_KEYS = [
        'history', 'vision', 'principal', 'npsn', 'accreditation',
        'address', 'phone', 'email', 'office_hours', 'map_url',
        'admission_url', 'admission_requirements',
    ];

    public static function path(): string
    {
        return (string) (config('site.settings_path') ?: storage_path('app/site-settings.json'));
    }

    public static function load(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            Log::warning('Berkas pengaturan situs tidak bisa dibaca; memakai isi bawaan.');

            return [];
        }

        return $data;
    }

    public static function apply(): void
    {
        $data = self::load();
        foreach (self::TEXT_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                config(["site.{$key}" => self::text($data[$key])]);
            }
        }
        if (isset($data['missions']) && is_array($data['missions'])) {
            config(['site.missions' => array_values(array_filter(array_map(self::text(...), $data['missions'])))]);
        }
        if (isset($data['admission_schedule']) && is_array($data['admission_schedule'])) {
            $schedule = config('site.admission_schedule');
            foreach (array_keys($schedule) as $label) {
                if (array_key_exists($label, $data['admission_schedule'])) {
                    $schedule[$label] = self::text($data['admission_schedule'][$label]);
                }
            }
            config(['site.admission_schedule' => $schedule]);
        }
        if (isset($data['stats']) && is_array($data['stats'])) {
            $stats = config('site.stats');
            foreach ($stats as $i => $stat) {
                if (array_key_exists($i, $data['stats'])) {
                    $stats[$i]['value'] = self::text($data['stats'][$i]);
                }
            }
            config(['site.stats' => $stats]);
        }
    }

    public static function save(array $data): void
    {
        $path = self::path();
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true)) {
            throw new RuntimeException('Folder penyimpanan tidak bisa dibuat.');
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Berkas pengaturan tidak bisa ditulis.');
        }
        self::apply();
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
