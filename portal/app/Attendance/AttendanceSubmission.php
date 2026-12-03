<?php

declare(strict_types=1);

namespace App\Attendance;

final class AttendanceSubmission
{
    /**
     * $payload adalah form yang sudah diparsing. Tiga argumen lainnya berasal dari
     * server: array ID roster berizin, versi pertemuan (int), dan status tercatat (bool).
     * Bentuk utama: attendance[ID][status|note]. Alternatif: list baris dengan student_id.
     * Jangan keyBy() list sebelum validasi karena ID ganda akan hilang.
     * PHP juga bisa menimpa kunci form yang berulang saat parsing: duplikat di data
     * mentah HTTP hanya dapat ditolak di batas HTTP sebelum informasi itu hilang.
     *
     * Tidak menyimpan, mengaudit, atau mengirim pesan. Saat menyimpan, pemanggil
     * tetap harus memeriksa versi secara atomik bersama penulisan absensi dan audit.
     *
     * @return array{ok:true, version:int, reason:?string, records:list<array{student_id:string, status:string, note:?string}>}
     *       | array{ok:false, category:'context'|'validation'|'conflict', errors:array<string,string>}
     */
    public static function validate(mixed $payload, mixed $rosterIds, mixed $expectedVersion, mixed $alreadyRecorded): array
    {
        if (!is_int($expectedVersion) || $expectedVersion < 0 || !is_bool($alreadyRecorded)) {
            return self::error('context', 'version', 'Versi atau status pencatatan pertemuan dari server tidak valid.');
        }
        if (!is_array($rosterIds) || $rosterIds === []) {
            return self::error('context', 'attendance', 'Daftar siswa pertemuan belum tersedia.');
        }

        $roster = [];
        foreach ($rosterIds as $value) {
            $id = self::studentId($value);
            if ($id === null || isset($roster[$id])) {
                return self::error('context', 'attendance', 'Daftar siswa pertemuan memuat ID tidak valid atau berulang.');
            }
            $roster[$id] = $id;
        }

        if (!is_array($payload)) {
            return self::error('validation', 'attendance', 'Format formulir absensi tidak valid.');
        }
        $version = $payload['version'] ?? null;
        if ((!is_string($version) && !is_int($version)) || !self::isDecimal((string) $version)) {
            return self::error('validation', 'version', 'Versi wajib berupa bilangan bulat nonnegatif tanpa tanda atau nol tambahan.');
        }
        // Bandingkan sebagai teks: cast ke int dapat menyamakan dua versi saat overflow.
        if ((string) $version !== (string) $expectedVersion) {
            return self::error('conflict', 'version', 'Versi absensi berbeda. Muat ulang pertemuan sebelum menyimpan.');
        }

        $rows = $payload['attendance'] ?? null;
        if (!is_array($rows) || $rows === []) {
            return self::error('validation', 'attendance', 'Isi kehadiran setiap siswa dalam daftar pertemuan.');
        }
        $explicitIds = array_is_list($rows) && is_array($rows[0]) && array_key_exists('student_id', $rows[0]);
        $fields = ['status' => true, 'note' => true];
        if ($explicitIds) {
            $fields['student_id'] = true;
        }

        $records = [];
        foreach ($rows as $key => $row) {
            if (!is_array($row) || array_diff_key($row, $fields) !== []) {
                return self::error('validation', 'attendance', 'Format baris absensi tidak valid. Jangan campur ID pada kunci dan pada isian.');
            }
            $id = self::studentId($explicitIds ? ($row['student_id'] ?? null) : $key);
            if ($id === null || !isset($roster[$id])) {
                return self::error('validation', 'attendance', 'ID siswa tidak valid atau tidak terdaftar pada pertemuan ini.');
            }
            if (isset($records[$id])) {
                return self::error('validation', 'attendance', 'Satu siswa tidak boleh dicatat dua kali.');
            }
            $status = $row['status'] ?? null;
            if (!in_array($status, ['present', 'excused', 'sick', 'absent'], true)) {
                return self::error('validation', "attendance.$id.status", 'Pilih Hadir, Izin, Sakit, atau Alpa untuk siswa ini.');
            }
            $note = $row['note'] ?? null;
            if ($note !== null && !self::validText($note, 250)) {
                return self::error('validation', "attendance.$id.note", 'Catatan harus berupa teks, maksimal 250 karakter.');
            }
            $records[$id] = ['student_id' => $id, 'status' => $status, 'note' => self::trimText($note ?? '')];
        }

        $ordered = [];
        foreach ($roster as $id) {
            if (!isset($records[$id])) {
                return self::error('validation', "attendance.$id.status", 'Kehadiran siswa ini belum diisi.');
            }
            $ordered[] = $records[$id];
        }

        $reason = null; // Pengisian awal tidak membawa alasan koreksi, sekalipun dikirim klien.
        if ($alreadyRecorded) {
            $input = $payload['reason'] ?? null;
            if (!self::validText($input, 500) || ($reason = self::trimText($input)) === null) {
                return self::error('validation', 'reason', 'Isi alasan koreksi berupa teks, maksimal 500 karakter.');
            }
        }

        return ['ok' => true, 'version' => $expectedVersion, 'reason' => $reason, 'records' => $ordered];
    }

    private static function isDecimal(string $value): bool
    {
        return preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) === 1;
    }

    private static function studentId(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value >= 0 ? (string) $value : null;
        }
        // Pertahankan ID teks apa adanya; jangan samakan 01, +1, atau 1e0 dengan 1.
        if (!is_string($value) || $value === '' || preg_match('/\A\s|\s\z/u', $value) !== 0) {
            return null;
        }

        return is_numeric($value) && !self::isDecimal($value) ? null : $value;
    }

    private static function validText(mixed $value, int $limit): bool
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $limit;
    }

    private static function trimText(string $value): ?string
    {
        $text = preg_replace('/\A\s+|\s+\z/u', '', $value);

        return $text === '' ? null : $text;
    }

    private static function error(string $category, string $field, string $message): array
    {
        return ['ok' => false, 'category' => $category, 'errors' => [$field => $message]];
    }
}