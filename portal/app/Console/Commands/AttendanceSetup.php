<?php

namespace App\Console\Commands;

use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class AttendanceSetup extends Command
{
    protected $signature = 'attendance:setup {file : CSV setup UTF-8 lokal} {--dry-run : Periksa tanpa menulis} {--apply : Terapkan satu batch}';

    protected $description = 'Periksa atau impor master dan periode tugas/keanggotaan. Tidak mengubah akun atau izin.';

    private const MASTERS = ['class' => 'classes', 'subject' => 'subjects', 'student' => 'students'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply === (bool) $this->option('dry-run')) {
            $this->error('Pilih tepat satu: --dry-run atau --apply.');

            return self::FAILURE;
        }

        try {
            $path = realpath($this->argument('file'));
            $csv = $path !== false && is_file($path) && is_readable($path)
                ? @file_get_contents($path, false, null, 0, 262145) : false;
            if ($csv === false || strlen($csv) > 262144 || ! mb_check_encoding($csv, 'UTF-8')) {
                throw new DomainException('Gunakan berkas CSV UTF-8 lokal yang dapat dibaca, maksimal 256 KiB.');
            }
            [$masters, $periods] = $this->parse($csv);
            [$new, $same] = DB::transaction(fn () => $this->process($masters, $periods, $apply), 3);
        } catch (DomainException $e) {
            $this->error($e->getMessage().' Batch tidak diterapkan.');

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Database menolak batch. Periksa migration/koneksi atau ulangi dry-run setelah konflik.');

            return self::FAILURE;
        }
        $this->info(($apply ? 'Apply selesai' : 'Dry-run tanpa penulisan').": baru {$new}, identik {$same}. SHA-256: ".hash('sha256', $csv));

        return self::SUCCESS;
    }

    private function parse(string $csv): array
    {
        $masters = $periods = $windows = [];
        $count = 0;
        foreach (preg_split('/\r\n|\n|\r/', preg_replace('/^\xEF\xBB\xBF/', '', $csv)) as $i => $line) {
            $n = $i + 1;
            if (trim($line) === '') {
                continue;
            }
            if (++$count > 500) {
                throw new DomainException('Batas satu batch 500 baris data.');
            }
            // Satu record per baris, tanpa multiline. Tolak quote rusak yang ditoleransi str_getcsv.
            if (! preg_match('/\A(?:[^",]*|"(?:[^"]|"")*")(?:,(?:[^",]*|"(?:[^"]|"")*"))*\z/', $line)) {
                throw new DomainException("Baris {$n}: format CSV tidak sah.");
            }
            $fields = array_map('trim', str_getcsv($line, ',', '"', ''));
            $type = array_shift($fields);
            if (isset(self::MASTERS[$type])) {
                if (count($fields) !== ($type === 'subject' ? 3 : 2) || ! $this->validKey($fields[0])
                    || $fields[1] === '' || mb_strlen($fields[1]) > 255 || preg_match('/\p{C}/u', $fields[1])
                    || ($type === 'subject' && ! in_array($fields[2], ['0', '1'], true))) {
                    throw new DomainException("Baris {$n}: kolom master, kode, nama, atau status aktif tidak sah.");
                }
                [$key, $name] = $fields;
                $table = self::MASTERS[$type];
                if (isset($masters[$table][$key])) {
                    throw new DomainException("Baris {$n}: duplikat kode master dalam berkas.");
                }
                $values = ['name' => $name];
                if ($type === 'subject') {
                    $values['is_active'] = (int) $fields[2];
                }
                $masters[$table][$key] = [$n, $values];

                continue;
            }
            if (! in_array($type, ['membership', 'assignment'], true) || count($fields) !== 4) {
                throw new DomainException("Baris {$n}: jenis atau jumlah kolom tidak dikenal.");
            }
            [$owner, $class, $start, $end] = $fields;
            if (! $this->validKey($class) || ($type === 'membership' ? ! $this->validKey($owner)
                : ! preg_match('/\A[1-9][0-9]{0,17}\z/', $owner))) {
                throw new DomainException("Baris {$n}: kode master atau ID akun tidak sah.");
            }
            if (! $this->validDate($start) || ($end !== '' && (! $this->validDate($end) || $end < $start))) {
                throw new DomainException("Baris {$n}: tanggal/periode tidak sah.");
            }
            $end = $end === '' ? null : $end;
            // Satu kelas per siswa pada satu tanggal; satu guru boleh menangani beberapa kelas.
            $scope = $type === 'membership' ? "s:$owner" : "u:$owner:$class";
            foreach ($windows[$scope] ?? [] as [$from, $to]) {
                if (($to === null || $start <= $to) && ($end === null || $from <= $end)) {
                    throw new DomainException("Baris {$n}: periode duplikat atau bertumpuk dalam berkas.");
                }
            }
            $windows[$scope][] = [$start, $end];
            $periods[] = [$n, $type, $owner, $class, $start, $end];
        }
        if ($count === 0) {
            throw new DomainException('Berkas kosong.');
        }

        return [$masters, $periods];
    }

    private function validKey(string $key): bool
    {
        return preg_match('/\A[A-Z][A-Z0-9_-]{0,31}\z/', $key) === 1;
    }

    private function validDate(string $date): bool
    {
        return preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $date, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function process(array $masters, array $periods, bool $apply): array
    {
        $ids = [];
        $new = $same = 0;
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        foreach ($masters as $table => $items) {
            foreach ($items as $key => [$n, $values]) {
                $master = DB::table($table)->where('setup_key', $key)->lockForUpdate()->first();
                if ($master !== null) {
                    if ($master->name !== $values['name'] || (isset($values['is_active']) && (int) $master->is_active !== $values['is_active'])) {
                        throw new DomainException("Baris {$n}: kode sudah ada dengan isi master berbeda.");
                    }
                    $ids[$table][$key] = $master->id;
                    ++$same;
                } else {
                    // null adalah master virtual dry-run, bukan ID yang akan ditulis.
                    $ids[$table][$key] = $apply ? DB::table($table)->insertGetId(['setup_key' => $key] + $values + $stamp) : null;
                    ++$new;
                }
            }
        }
        foreach ($periods as [$n, $type, $owner, $class, $start, $end]) {
            $classId = $this->resolve($ids, 'classes', $class, $n);
            if ($type === 'membership') {
                $table = 'class_memberships';
                $ownerId = $this->resolve($ids, 'students', $owner, $n);
                $scope = ['student_id' => $ownerId];
            } else {
                $table = 'teaching_assignments';
                $ownerId = DB::table('users')->where('id', $owner)->lockForUpdate()->value('id');
                if ($ownerId === null) {
                    throw new DomainException("Baris {$n}: akun pribadi tidak ditemukan.");
                }
                $scope = ['user_id' => $ownerId, 'class_id' => $classId];
            }

            $matches = DB::table($table)->where($scope)
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start))
                ->when($end !== null, fn ($q) => $q->where('start_date', '<=', $end))
                ->lockForUpdate()->limit(2)->get();
            if ($matches->isNotEmpty()) {
                $match = $matches->first();
                if ($matches->count() !== 1 || (string) $match->class_id !== (string) $classId
                    || $match->start_date !== $start || $match->end_date !== $end) {
                    throw new DomainException("Baris {$n}: periode bertentangan dengan riwayat database.");
                }
                ++$same;
            } else {
                if ($apply) {
                    DB::table($table)->insert($scope + ['class_id' => $classId, 'start_date' => $start, 'end_date' => $end] + $stamp);
                }
                ++$new;
            }
        }

        return [$new, $same];
    }

    private function resolve(array &$ids, string $table, string $key, int $n): ?int
    {
        if (! array_key_exists($key, $ids[$table] ?? [])) {
            $id = DB::table($table)->where('setup_key', $key)->lockForUpdate()->value('id');
            if ($id === null) {
                throw new DomainException("Baris {$n}: rujukan kode {$table} tidak ditemukan.");
            }
            $ids[$table][$key] = $id;
        }

        return $ids[$table][$key];
    }
}