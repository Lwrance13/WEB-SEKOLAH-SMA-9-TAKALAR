<?php

declare(strict_types=1);

namespace App\Attendance;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class AttendanceSummary
{
    // Urutan kolom teacher.report (config/attendance.php).
    private const ZERO_COUNTS = ['present' => 0, 'excused' => 0, 'sick' => 0, 'absent' => 0];

    /**
     * Pemanggil WAJIB memeriksa izin kelas sebelum menjalankan kueri dan membatasi
     * kueri ke pertemuan yang boleh dibaca guru. Filter di sini bukan otorisasi;
     * null atau '' berarti semua kelas dalam hasil kueri yang SUDAH berizin.
     *
     * Kirim satu array per pasangan (meeting_id, student_id) dari roster pertemuan.
     * class_id dan class_name berasal dari kelas saat pertemuan, bukan kelas sekarang.
     * date adalah Y-m-d WITA atau objek waktu dengan zona yang diketahui. Sertakan
     * status secara eksplisit: null jika tidak ada catatan, termasuk jadwal mendatang.
     * Pertemuan tanpa roster tidak menyumbang baris. Jangan kirim catatan medis.
     *
     * periodValue memakai Y-m-d untuk day atau Y-m untuk month (kalender WITA).
     * ID harus bilangan bulat positif atau string desimal kanonis tanpa nol di depan.
     * Seluruh masukan diperiksa, termasuk duplikat di luar filter. Dalam satu grup,
     * nama tampilan harus konsisten; adapter tidak memilih nama jika masukan ambigu.
     *
     * Untuk teacher.report: $rows = collect(AttendanceSummary::summarize(...)).
     * Daftar $meetings untuk header berasal dari kueri pertemuan berizin terpisah:
     * jumlah pertemuan tanpa roster tidak bisa disimpulkan dari baris siswa.
     *
     * @param iterable<array{meeting_id: int|string, student_id: int|string, student_name: string,
     *     class_id: int|string, class_name: string, date: string|DateTimeInterface, status: ?string}> $rows
     * @return list<object{student: object{id: string, name: string}, class_id: string, class_name: string,
     *     counts: array{present: int, excused: int, sick: int, absent: int}, unrecorded: int, total: int}>
     */
    public static function summarize(iterable $rows, mixed $period, mixed $periodValue, mixed $classId = null): array
    {
        if (!in_array($period, ['day', 'month'], true)) {
            throw new InvalidArgumentException('period harus day atau month.');
        }
        if (!is_string($periodValue) || !self::validDate($period === 'day' ? $periodValue : $periodValue.'-01')) {
            throw new InvalidArgumentException('Tanggal atau bulan tidak valid untuk period ini.');
        }
        $filter = $classId === null || $classId === '' ? null : self::id($classId, 'class_id');
        $wita = new DateTimeZone('Asia/Makassar');
        $seen = [];
        $groups = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !array_key_exists('status', $row)) {
                throw new InvalidArgumentException('Baris roster harus berupa array dengan kolom status.');
            }
            $meeting = self::id($row['meeting_id'] ?? null, 'meeting_id');
            $student = self::id($row['student_id'] ?? null, 'student_id');
            $class = self::id($row['class_id'] ?? null, 'class_id');
            $studentName = self::name($row['student_name'] ?? null, 'student_name');
            $className = self::name($row['class_name'] ?? null, 'class_name');
            $date = $row['date'] ?? null;
            if ($date instanceof DateTimeInterface) {
                $date = DateTimeImmutable::createFromInterface($date)->setTimezone($wita)->format('Y-m-d');
            }
            if (!is_string($date) || !self::validDate($date)) {
                throw new InvalidArgumentException('date harus tanggal WITA yang valid.');
            }
            $status = $row['status'];
            if ($status !== null && (!is_string($status) || !isset(self::ZERO_COUNTS[$status]))) {
                throw new InvalidArgumentException('status tidak dikenal.');
            }
            $pair = $meeting.':'.$student;
            if (isset($seen[$pair])) {
                throw new InvalidArgumentException('Pasangan meeting_id dan student_id duplikat.');
            }
            $seen[$pair] = true;

            if (($filter !== null && $class !== $filter)
                || ($period === 'day' ? $date : substr($date, 0, 7)) !== $periodValue) {
                continue;
            }
            $key = $class.':'.$student;
            $group = $groups[$key] ??= (object) [
                'student' => (object) ['id' => $student, 'name' => $studentName],
                'class_id' => $class,
                'class_name' => $className,
                'counts' => self::ZERO_COUNTS,
                'unrecorded' => 0,
                'total' => 0,
            ];
            if ($group->student->name !== $studentName || $group->class_name !== $className) {
                throw new InvalidArgumentException('Nama tampilan berbeda dalam satu grup siswa dan kelas.');
            }
            if ($status === null) {
                ++$group->unrecorded;
            } else {
                ++$group->counts[$status];
            }
            ++$group->total;
        }

        return array_values($groups);
    }

    private static function validDate(string $value): bool
    {
        return preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function id(mixed $value, string $field): string
    {
        if ((is_int($value) && $value > 0) || (is_string($value) && preg_match('/\A[1-9][0-9]*\z/', $value) === 1)) {
            return (string) $value;
        }
        throw new InvalidArgumentException("$field harus ID desimal positif yang kanonis.");
    }

    private static function name(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("$field harus berisi nama.");
        }
        return $value;
    }
}