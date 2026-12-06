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

    /** Snapshot untuk tiga lembar impor; tidak memuat absensi, akun lain, atau kunci internal. */
    public function exportRows(string $date): array
    {
        return DB::transaction(function () use ($date): array {
            $students = $this->activeOn(DB::table('class_memberships as m'), $date, 'm.')
                ->join('classes as c', 'c.id', '=', 'm.class_id')->join('students as s', 's.id', '=', 'm.student_id')
                ->orderBy('c.name')->orderBy('s.name')->orderBy('s.id')
                ->get(['s.name', 's.setup_key', 'c.name as class_name']);
            $teachers = $this->activeOn(DB::table('teaching_assignments as a'), $date, 'a.')
                ->join('classes as c', 'c.id', '=', 'a.class_id')->join('users as u', 'u.id', '=', 'a.user_id')
                ->join('user_permissions as p', 'p.user_id', '=', 'u.id')->where('p.permission', 'manage-attendance')
                ->orderBy('c.name')->orderBy('u.name')->orderBy('u.id')->get(['u.email', 'c.name as class_name']);

            return [
                'Siswa' => $students->map(static fn ($s) => [$s->name, $s->class_name,
                    str_starts_with((string) $s->setup_key, 'NIS-') ? substr($s->setup_key, 4) : null])->all(),
                'Guru' => $teachers->map(static fn ($u) => [$u->email, $u->class_name])->all(),
                'Mapel' => DB::table('subjects')->where('is_active', true)->orderBy('name')->orderBy('id')
                    ->pluck('name')->map(static fn ($name) => [$name])->all(),
            ];
        });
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

    public function renameClass(int $id, string $name): void
    {
        $this->assertUniqueName('classes', $id, $name, "Kelas {$name} sudah ada.");
        DB::table('classes')->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
    }

    /** Hapus kelas yang belum dipakai beserta relasinya, tanpa menghapus data induk siswa. */
    public function deleteClass(int $id): void
    {
        DB::table('classes')->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Kelas sudah dihapus.');
        if (DB::table('schedules')->where('class_id', $id)->exists() || DB::table('meetings')->where('class_id', $id)->exists()) {
            throw new DomainException('Kelas ini sudah punya jadwal atau absensi sehingga tidak bisa dihapus. Keluarkan siswanya dan akhiri penugasan guru saja.');
        }
        DB::table('class_memberships')->where('class_id', $id)->delete();
        DB::table('teaching_assignments')->where('class_id', $id)->delete();
        DB::table('classes')->where('id', $id)->delete();
    }

    public function updateStudent(int $id, string $name, ?string $nis): void
    {
        $student = DB::table('students')->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Siswa sudah dihapus.');
        $key = $student->setup_key;
        if ($nis !== null) {
            $owner = DB::table('students')->where('setup_key', 'NIS-'.$nis)->where('id', '!=', $id)->value('name');
            if ($owner !== null) {
                throw new DomainException("NIS {$nis} sudah dipakai {$owner}.");
            }
            $key = 'NIS-'.$nis;
        } elseif (str_starts_with((string) $key, 'NIS-')) {
            $key = null;
        }
        DB::table('students')->where('id', $id)->update(['name' => $name, 'setup_key' => $key, 'updated_at' => now()]);
    }

    /** Hapus siswa yang salah masuk. Siswa yang sudah punya absensi cukup dikeluarkan dari kelas. */
    public function deleteStudent(int $id): void
    {
        DB::table('students')->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Siswa sudah dihapus.');
        if (DB::table('meeting_rosters')->where('student_id', $id)->exists()) {
            throw new DomainException('Siswa ini sudah punya riwayat absensi sehingga tidak bisa dihapus. Gunakan tombol Keluarkan.');
        }
        DB::table('class_memberships')->where('student_id', $id)->delete();
        DB::table('students')->where('id', $id)->delete();
    }

    public function renameSubject(int $id, string $name): void
    {
        $this->assertUniqueName('subjects', $id, $name, "Mapel {$name} sudah ada.");
        DB::table('subjects')->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
    }

    public function deleteSubject(int $id): void
    {
        DB::table('subjects')->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Mapel sudah dihapus.');
        if (DB::table('schedules')->where('subject_id', $id)->exists() || DB::table('meetings')->where('subject_id', $id)->exists()) {
            throw new DomainException('Mapel ini sudah dipakai di jadwal guru sehingga tidak bisa dihapus. Nonaktifkan saja agar tidak bisa dipilih lagi.');
        }
        DB::table('subjects')->where('id', $id)->delete();
    }

    /** Akhiri semua penugasan guru mulai hari ini, misalnya saat peran Guru dicabut. */
    public function endTeacherAssignments(int $userId): int
    {
        $today = self::today();
        $deleted = DB::table('teaching_assignments')->where('user_id', $userId)->where('start_date', '>=', $today)->delete();
        $ended = DB::table('teaching_assignments')->where('user_id', $userId)->where('start_date', '<', $today)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->update(['end_date' => $this->dayBefore($today), 'updated_at' => now()]);

        return $deleted + $ended;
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
        $current = $open->first(fn ($m) => $m->start_date <= $date);
        // Impor ulang kelas aktif tidak mengubah periode, termasuk jika sudah ada rencana pindah.
        if ($current !== null && (int) $current->class_id === $classId) {
            return 'same';
        }
        if ($open->contains(fn ($m) => $m->start_date > $date)) {
            throw new DomainException("{$name} sudah dijadwalkan masuk kelas lain setelah tanggal berlaku.");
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
        if ($open->contains(fn ($a) => $a->start_date <= $date)) {
            return false;
        }
        if ($open->isNotEmpty()) {
            throw new DomainException('Guru ini sudah dijadwalkan mengajar kelas ini mulai tanggal lain.');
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

    private function assertUniqueName(string $table, int $id, string $name, string $message): void
    {
        DB::table($table)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Data sudah dihapus.');
        if (DB::table($table)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->where('id', '!=', $id)->exists()) {
            throw new DomainException($message);
        }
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
