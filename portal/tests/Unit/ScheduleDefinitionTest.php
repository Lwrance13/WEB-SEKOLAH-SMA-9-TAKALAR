<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Attendance\InvalidSchedule;
use App\Attendance\ScheduleDefinition;
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduleDefinitionTest extends TestCase
{
    private const ONCE = [
        'kind' => 'once', 'date' => '2024-02-29',
        'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1-2',
    ];

    private const WEEKLY = [
        'kind' => 'weekly', 'weekday' => '4', 'start_date' => '2024-02-29', 'end_date' => '2024-03-14',
        'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1-2',
    ];

    public function test_once_keeps_local_date_and_times_and_ignores_weekly_fields(): void
    {
        $label = str_repeat('é', 30);
        $schedule = ScheduleDefinition::fromForm([
            'period' => "\t$label\u{00a0}", 'start_time' => '00:00', 'end_time' => '23:59',
            'weekday' => [], 'start_date' => 'not a date', 'end_date' => null,
        ] + self::ONCE);

        self::assertSame('once', $schedule->kind);
        self::assertNull($schedule->weekday);
        self::assertSame('00:00', $schedule->startTime);
        self::assertSame('23:59', $schedule->endTime);
        self::assertSame($label, $schedule->period);
        self::assertSame('Asia/Makassar', $schedule->startDate->getTimezone()->getName());
        self::assertSame('2024-02-29 00:00 +08:00', $schedule->startDate->format('Y-m-d H:i P'));
        self::assertEquals($schedule->startDate, $schedule->endDate);
        self::assertSame(['2024-02-29'], self::datesOf($schedule));
    }

    public function test_weekly_normalizes_weekday_preserves_range_and_ignores_once_date(): void
    {
        $schedule = ScheduleDefinition::fromForm(['start_date' => '2024-02-28', 'date' => ['invalid']] + self::WEEKLY);

        self::assertSame('weekly', $schedule->kind);
        self::assertSame(4, $schedule->weekday);
        self::assertSame('2024-02-28', $schedule->startDate->format('Y-m-d'));
        self::assertSame('2024-03-14', $schedule->endDate->format('Y-m-d'));
        self::assertSame(['2024-02-29', '2024-03-07', '2024-03-14'], self::datesOf($schedule));
    }

    #[DataProvider('calendarRanges')]
    public function test_generates_only_matching_dates_inclusive(string $start, string $end, int $weekday, array $expected): void
    {
        $schedule = ScheduleDefinition::fromForm(['start_date' => $start, 'end_date' => $end, 'weekday' => $weekday] + self::WEEKLY);
        self::assertSame($expected, self::datesOf($schedule));
    }

    public static function calendarRanges(): iterable
    {
        yield 'Minggu tunggal' => ['2024-03-03', '2024-03-03', 7, ['2024-03-03']];
        yield 'Senin termasuk tahun baru' => ['2023-12-25', '2024-01-13', 1, ['2023-12-25', '2024-01-01', '2024-01-08']];
        yield 'awal dan akhir bukan hari pilihan' => ['2024-02-24', '2024-03-01', 4, ['2024-02-29']];
        yield 'tahun minimum' => ['1000-01-01', '1000-01-01', 3, ['1000-01-01']];
        yield 'Jumat terakhir tahun maksimum' => ['9999-12-23', '9999-12-31', 5, ['9999-12-24', '9999-12-31']];
    }

    public function test_long_range_can_be_read_one_date_at_a_time(): void
    {
        $schedule = ScheduleDefinition::fromForm(['start_date' => '1000-01-01', 'end_date' => '9999-12-31', 'weekday' => 3] + self::WEEKLY);
        $dates = $schedule->dates();
        self::assertInstanceOf(Generator::class, $dates);
        self::assertSame('1000-01-01', $dates->current()->format('Y-m-d'));
        $dates->next();
        self::assertSame('1000-01-08', $dates->current()->format('Y-m-d'));
        self::assertSame('1000-01-01', $schedule->dates()->current()->format('Y-m-d'));
    }

    #[DataProvider('invalidFields')]
    public function test_rejects_invalid_input_with_a_message_for_the_blade_field(array $form, string $field): void
    {
        try {
            ScheduleDefinition::fromForm($form);
            self::fail("Seharusnya isian $field ditolak.");
        } catch (InvalidSchedule $error) {
            self::assertSame([$field], array_keys($error->errors));
            self::assertNotSame('', $error->errors[$field]);
        }
    }

    public static function invalidFields(): iterable
    {
        foreach (['monthly', '', null, []] as $i => $kind) {
            yield "jenis tidak sah $i" => [['kind' => $kind] + self::ONCE, 'kind'];
        }
        foreach (['2023-02-29', '2024-04-31', '2024-00-01', '2024-01-00', '2024-2-29', '2024-02-9',
            '2024-02-29T00:00', "2024-02-29\n", '0000-00-00', '0999-12-31', '10000-01-01', null, []] as $i => $date) {
            yield "tanggal sekali tidak sah $i" => [['date' => $date] + self::ONCE, 'date'];
        }
        foreach (['8:00', '08:0', '08:00:00', '24:00', '08:60', ' 08:00', "08:00\n", null, []] as $i => $time) {
            yield "jam mulai tidak sah $i" => [['start_time' => $time] + self::ONCE, 'start_time'];
        }
        foreach (['09:60', null, '08:00', '07:59', '00:00'] as $i => $end) {
            yield "jam selesai tidak sah $i" => [['end_time' => $end] + self::WEEKLY, 'end_time'];
        }
        foreach (['', " \t\r\n", "\u{00a0}", null, [], str_repeat('é', 31)] as $i => $period) {
            yield "label tidak sah $i" => [['period' => $period] + self::ONCE, 'period'];
        }
        foreach ([0, 8, -1, '04', '4.0', ' 4', true, 4.0, null, []] as $i => $weekday) {
            yield "hari bukan ISO $i" => [['weekday' => $weekday] + self::WEEKLY, 'weekday'];
        }
        yield 'mingguan tanpa tanggal mulai' => [['start_date' => null] + self::WEEKLY, 'start_date'];
        yield 'mingguan tanpa tanggal akhir' => [['end_date' => null] + self::WEEKLY, 'end_date'];
        yield 'tanggal akhir tidak valid' => [['end_date' => '2024-02-30'] + self::WEEKLY, 'end_date'];
        yield 'tanggal terbalik' => [['end_date' => '2024-02-22'] + self::WEEKLY, 'end_date'];
        yield 'rentang melewatkan Kamis' => [['start_date' => '2024-03-01', 'end_date' => '2024-03-06'] + self::WEEKLY, 'end_date'];
        yield 'hari selanjutnya di luar tahun maksimum' => [['start_date' => '9999-12-31', 'end_date' => '9999-12-31'] + self::WEEKLY, 'end_date'];
    }

    public function test_missing_weekly_fields_report_actionable_errors_together(): void
    {
        try {
            ScheduleDefinition::fromForm(['kind' => 'weekly', 'date' => '2024-02-29']);
            self::fail('Isian mingguan wajib seharusnya ditolak.');
        } catch (InvalidSchedule $error) {
            self::assertEqualsCanonicalizing(['start_time', 'end_time', 'period', 'weekday', 'start_date', 'end_date'], array_keys($error->errors));
            self::assertStringContainsString('WITA', $error->errors['end_time']);
            self::assertStringContainsString('Senin', $error->errors['weekday']);
        }
    }

    #[DataProvider('schedulePairs')]
    public function test_overlap_is_symmetric_and_requires_a_shared_date_and_time(array $left, array $right, bool $expected): void
    {
        $a = ScheduleDefinition::fromForm($left);
        $b = ScheduleDefinition::fromForm($right);
        self::assertSame($expected, $a->overlaps($b));
        self::assertSame($expected, $b->overlaps($a));
    }

    public static function schedulePairs(): iterable
    {
        yield 'identik' => [self::ONCE, self::ONCE, true];
        yield 'satu interval di dalam yang lain' => [self::ONCE, ['start_time' => '08:15', 'end_time' => '08:45'] + self::ONCE, true];
        yield 'bersambung tepat' => [self::ONCE, ['start_time' => '09:00', 'end_time' => '10:00'] + self::ONCE, false];
        yield 'selisih satu menit' => [self::ONCE, ['start_time' => '09:01', 'end_time' => '10:00'] + self::ONCE, false];
        yield 'bertumpang tindih satu menit' => [self::ONCE, ['start_time' => '08:59', 'end_time' => '10:00'] + self::ONCE, true];
        yield 'jam sama di tanggal berbeda' => [self::ONCE, ['date' => '2024-03-07'] + self::ONCE, false];
        yield 'sekali bertemu kemunculan terakhir' => [self::WEEKLY, ['date' => '2024-03-14'] + self::ONCE, true];
        yield 'sekali di luar rangkaian' => [self::WEEKLY, ['date' => '2024-03-21'] + self::ONCE, false];
        yield 'mingguan bertemu di tengah rangkaian' => [self::WEEKLY, ['start_date' => '2024-03-01', 'end_date' => '2024-03-08'] + self::WEEKLY, true];
        // Kedua rentang memuat 1–2 Maret, tetapi Kamis jatuh pada 29 Februari dan 7 Maret.
        yield 'rentang beririsan tanpa tanggal pertemuan bersama' => [
            ['end_date' => '2024-03-02'] + self::WEEKLY,
            ['start_date' => '2024-03-01'] + self::WEEKLY,
            false,
        ];
        yield 'rentang sama dengan hari berbeda' => [self::WEEKLY, ['weekday' => 5] + self::WEEKLY, false];
    }

    private static function datesOf(ScheduleDefinition $schedule): array
    {
        return array_map(static fn (DateTimeImmutable $day) => $day->format('Y-m-d'), iterator_to_array($schedule->dates()));
    }
}