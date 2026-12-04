<?php

declare(strict_types=1);

namespace App\Attendance;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data kelas yang dikelola operator: kelas, mapel, keanggotaan siswa, dan penugasan guru.
 * Panggil di dalam DB::transaction; setiap pelanggaran aturan melempar DomainException.
 */
final class SchoolRoster
{
    public static function today(): string
    {
        return Carbon::today(ScheduleDefinition::TIMEZONE)->toDateString();
    }

    public static function cleanName(mixed $value, int $max = 255): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if ($name === '' || mb_strlen($name) > $max || preg_match('/\p{C}/u', $name)) {
            throw new DomainException("isi nama 1–{$max} karakter tanpa karakter khusus.");
        }

        return $name;
    }

    public static function cleanNis(mixed $value): ?string
    {
        $nis = strtoupper(trim((string) $value));
        if ($nis === '') {
            return null;
        }
        if (! preg_match('/\A[0-9A-Z-]{1,20}\z/', $nis)) {
            throw new DomainException('NIS hanya boleh angka/huruf, maksimal 20 karakter.');
        }

        return $nis;
    }

    /** @return array{0:int,1:bool} [id, baru] */
    public function findOrCreateClass(string $name): array
    {
        $id = DB::table('classes')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->orderBy('id')->value('id');
        if ($id !== null) {
            return [(int) $id, false];
        }

        return [(int) DB::table('classes')->insertGetId(['name' => $name] + $this->stamp()), true];
    }

    public function createClass(string $name): int
    {
        [$id, $new] = $this->findOrCreateClass($name);
        if (! $new) {
            throw new DomainException("Kelas {$name} sudah ada.");
        }

        return $id;
    }

    /** @return bool true jika mapel baru dibuat */
    public function addSubject(string $name): bool
    {
        if (DB::table('subjects')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->lockForUpdate()->exists()) {
            return false;
        }
        DB::table('subjects')->insert(['name' => $name, 'is_active' => true] + $this->stamp());

        return true;
    }

    /** @return 'new'|'moved'|'same' */
    public function addStudent(int $classId, string $name, ?string $nis, string $date): string
    {
        $student = $nis === null ? null
            : DB::table('students')->where('setup_key', 'NIS-'.$nis)->lockForUpdate()->first();
        if ($student !== null && mb_strtolower($student->name) !== mb_strtolower($name)) {
            throw new DomainException("NIS {$nis} sudah terdaftar atas nama {$student->name}.");
        }
        if ($student === null && $nis === null) {
            // Tanpa NIS, nama yang sama di kelas yang sama dianggap siswa yang sama.
            $same = $this->activeOn(DB::table('class_memberships as cm'), $date, 'cm.')
                ->join('students', 'students.id', '=', 'cm.student_id')
                ->where('cm.class_id', $classId)->whereRaw('LOWER(students.name) = ?', [mb_strtolower($name)])->exists();
            if ($same) {
                return 'same';
            }
        }
        if ($student === null) {
            $id = DB::table('students')->insertGetId(['name' => $name, 'setup_key' => $nis === null ? null : 'NIS-'.$nis] + $this->stamp());
            DB::table('class_memberships')->insert(['student_id' => $id, 'class_id' => $classId, 'start_date' => $date] + $this->stamp());

            return 'new';
        }

        $open = DB::table('class_memberships')->where('student_id', $student->id)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date))
            ->lockForUpdate()->get();
        if ($open->contains(fn ($m) => $m->start_date > $date)) {
            throw new DomainException("{$name} sudah dijadwalkan masuk kelas lain setelah tanggal berlaku.");
        }
        $current = $open->first();
        if ($current !== null && (int) $current->class_id === $classId) {
            return 'same';
        }
        if ($current !== null) {
            if ($current->start_date === $date) {
                throw new DomainException("{$name} baru masuk kelas lain pada tanggal yang sama.");
            }
            DB::table('class_memberships')->where('id', $current->id)
                ->update(['end_date' => $this->dayBefore($date), 'updated_at' => now()]);
        }
        DB::table('class_memberships')->insert(['student_id' => $student->id, 'class_id' => $classId, 'start_date' => $date] + $this->stamp());

        return $current !== null ? 'moved' : 'new';
    }

    /** @return bool true jika penugasan baru dibuat */
    public function assignTeacher(int $userId, int $classId, string $date): bool
    {
        $isTeacher = DB::table('user_permissions')->where('user_id', $userId)->where('permission', 'manage-attendance')->lockForUpdate()->exists();
        if (! $isTeacher) {
            throw new DomainException('Akun ini tidak memiliki peran Guru.');
        }
        $open = DB::table('teaching_assignments')->where('user_id', $userId)->where('class_id', $classId)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date))
            ->lockForUpdate()->get();
        if ($open->contains(fn ($a) => $a->start_date > $date)) {
            throw new DomainException('Guru ini sudah dijadwalkan mengajar kelas ini mulai tanggal lain.');
        }
        if ($open->isNotEmpty()) {
            return false;
        }
        DB::table('teaching_assignments')->insert(['user_id' => $userId, 'class_id' => $classId, 'start_date' => $date] + $this->stamp());

        return true;
    }

    /** Akhiri keanggotaan atau penugasan mulai hari ini; baris yang belum berjalan dihapus. */
    public function endPeriod(string $table, int $id, int $classId): void
    {
        $today = self::today();
        $row = DB::table($table)->where('id', $id)->where('class_id', $classId)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->lockForUpdate()->first();
        if ($row === null) {
            throw new DomainException('Data sudah tidak aktif.');
        }
        if ($row->start_date >= $today) {
            DB::table($table)->where('id', $id)->delete();
        } else {
            DB::table($table)->where('id', $id)->update(['end_date' => $this->dayBefore($today), 'updated_at' => now()]);
        }
    }

    public function activeOn($query, string $date, string $prefix = '')
    {
        return $query->where($prefix.'start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull($prefix.'end_date')->orWhere($prefix.'end_date', '>=', $date));
    }

    private function dayBefore(string $date): string
    {
        return Carbon::parse($date)->subDay()->toDateString();
    }

    private function stamp(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }
}
