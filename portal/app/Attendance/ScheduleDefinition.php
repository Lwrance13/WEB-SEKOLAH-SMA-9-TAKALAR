<?php

declare(strict_types=1);

namespace App\Attendance;

use DateTimeImmutable;
use DateTimeZone;
use Generator;

/** Pola waktu saja. Pemanggil memeriksa guru dari sesi, penugasan kelas, dan mapel aktif. */
final readonly class ScheduleDefinition
{
    public const TIMEZONE = 'Asia/Makassar';

    private function __construct(
        public string $kind,
        public string $startTime,
        public string $endTime,
        public string $period,
        public DateTimeImmutable $startDate,
        public DateTimeImmutable $endDate,
        public ?int $weekday,
        private DateTimeImmutable $firstOccurrence,
    ) {}

    /** @throws InvalidSchedule */
    public static function fromForm(array $input): self
    {
        $errors = [];
        $kind = $input['kind'] ?? null;
        $startTime = $input['start_time'] ?? null;
        $endTime = $input['end_time'] ?? null;
        if (!self::validTime($startTime)) {
            $errors['start_time'] = 'Isi jam mulai dalam format 24 jam WITA, misalnya 07:30.';
        }
        if (!self::validTime($endTime)) {
            $errors['end_time'] = 'Isi jam selesai dalam format 24 jam WITA, misalnya 09:00.';
        } elseif (!isset($errors['start_time']) && $endTime <= $startTime) {
            $errors['end_time'] = 'Jam selesai harus setelah jam mulai pada hari yang sama.';
        }

        $period = $input['period'] ?? null;
        $period = is_string($period) ? preg_replace('/\A\s+|\s+\z/u', '', $period) : null;
        if ($period === null || $period === '' || mb_strlen($period, 'UTF-8') > 30) {
            $errors['period'] = 'Isi label jam pelajaran dengan 1 sampai 30 karakter.';
        }

        $weekday = null;
        if ($kind === 'once') {
            $start = $end = $first = self::date($input['date'] ?? null);
            if ($start === null) {
                $errors['date'] = 'Isi tanggal pertemuan yang valid dalam format YYYY-MM-DD (tahun 1000–9999).';
            }
        } elseif ($kind === 'weekly') {
            $day = $input['weekday'] ?? null;
            if ((!is_int($day) && !is_string($day)) || !preg_match('/\A[1-7]\z/', (string) $day)) {
                $errors['weekday'] = 'Pilih hari mengajar dari Senin (1) sampai Minggu (7).';
            } else {
                $weekday = (int) $day;
            }
            $start = self::date($input['start_date'] ?? null);
            $end = self::date($input['end_date'] ?? null);
            if ($start === null) {
                $errors['start_date'] = 'Isi tanggal mulai yang valid dalam format YYYY-MM-DD (tahun 1000–9999).';
            }
            if ($end === null) {
                $errors['end_date'] = 'Isi tanggal akhir yang valid dalam format YYYY-MM-DD (tahun 1000–9999).';
            } elseif ($start !== null && $end < $start) {
                $errors['end_date'] = 'Tanggal akhir tidak boleh sebelum tanggal mulai.';
            } elseif ($start !== null && $weekday !== null) {
                $offset = ($weekday - (int) $start->format('N') + 7) % 7;
                $first = self::daysAfter($start, $offset);
                if ($first > $end) {
                    $errors['end_date'] = 'Rentang tanggal tidak memuat hari mengajar yang dipilih.';
                }
            }
        } else {
            $errors['kind'] = 'Pilih jenis jadwal sekali atau mingguan.';
        }

        if ($errors !== []) {
            throw new InvalidSchedule($errors);
        }

        return new self($kind, $startTime, $endTime, $period, $start, $end, $weekday, $first);
    }

    /** @return Generator<int, DateTimeImmutable> Tanggal pertemuan WITA, termasuk kedua batas bila cocok. */
    public function dates(): Generator
    {
        for ($date = $this->firstOccurrence; $date <= $this->endDate; $date = self::daysAfter($date, 7)) {
            yield $date;
        }
    }

    /** Ada pertemuan pada tanggal dan jam yang bertumpang tindih, terlepas dari guru/kelas. */
    public function overlaps(self $other): bool
    {
        // [mulai, selesai): pergantian kelas tepat pada jam selesai tidak bentrok.
        if ($this->endTime <= $other->startTime || $other->endTime <= $this->startTime) {
            return false;
        }

        // Jika harinya sama, kemunculan pertama yang lebih akhir adalah calon tanggal bersama pertama.
        return $this->firstOccurrence->format('N') === $other->firstOccurrence->format('N')
            && $this->firstOccurrence <= $other->endDate
            && $other->firstOccurrence <= $this->endDate;
    }

    private static function validTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $value) === 1;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(self::TIMEZONE));

        // PHP menggulirkan tanggal seperti 31 April ke bulan berikutnya; jangan menerimanya.
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function daysAfter(DateTimeImmutable $date, int $days): DateTimeImmutable
    {
        return $date->modify("+$days days")->setTime(0, 0);
    }
}