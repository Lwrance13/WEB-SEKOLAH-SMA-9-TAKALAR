<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Attendance\AttendanceSummary;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttendanceSummaryTest extends TestCase
{
    private function row(array $changes = []): array
    {
        return array_replace([
            'meeting_id' => 11, 'student_id' => 7, 'student_name' => 'Siswa Contoh',
            'class_id' => 3, 'class_name' => 'Kelas A', 'date' => '2028-02-29', 'status' => 'present',
        ], $changes);
    }

    public function test_two_meetings_on_one_day_are_counted_separately_without_exposing_notes(): void
    {
        $rows = AttendanceSummary::summarize([
            $this->row(),
            $this->row(['meeting_id' => 12, 'status' => 'sick', 'note' => 'Catatan privat fiktif']),
            $this->row(['meeting_id' => 13, 'date' => '2028-03-01', 'status' => 'absent']),
        ], 'day', '2028-02-29');

        self::assertCount(1, $rows);
        $row = $rows[0];
        self::assertSame(['id' => '7', 'name' => 'Siswa Contoh'], (array) $row->student);
        self::assertSame([
            'student' => $row->student, 'class_id' => '3', 'class_name' => 'Kelas A',
            'counts' => ['present' => 1, 'excused' => 0, 'sick' => 1, 'absent' => 0],
            'unrecorded' => 0, 'total' => 2,
        ], (array) $row);
    }

    public function test_midnight_in_wita_starts_a_new_day_and_month(): void
    {
        $roster = [
            $this->row(['date' => new DateTimeImmutable('2028-02-29T15:59:59.999999Z')]),
            $this->row(['date' => new DateTimeImmutable('2028-02-29T16:00:00Z'), 'meeting_id' => 12, 'status' => 'sick']),
            $this->row(['date' => '2028-03-31', 'meeting_id' => 13, 'status' => 'absent']),
        ];
        foreach ([['day', '2028-02-29'], ['month', '2028-02']] as [$period, $value]) {
            $row = AttendanceSummary::summarize($roster, $period, $value)[0];
            self::assertSame(['present' => 1, 'excused' => 0, 'sick' => 0, 'absent' => 0], $row->counts);
        }
        $day = AttendanceSummary::summarize($roster, 'day', '2028-03-01')[0];
        self::assertSame(['present' => 0, 'excused' => 0, 'sick' => 1, 'absent' => 0], $day->counts);
        $month = AttendanceSummary::summarize($roster, 'month', '2028-03')[0];
        self::assertSame(['present' => 0, 'excused' => 0, 'sick' => 1, 'absent' => 1], $month->counts);
        self::assertSame(2, $month->total);
    }

    public function test_class_move_keeps_historical_class_and_only_explicit_roster_pairs_contribute(): void
    {
        $roster = [
            $this->row(['date' => '2028-02-01']),
            $this->row(['date' => '2028-02-01', 'student_id' => 8, 'status' => 'excused']), // Same name, different ID.
            $this->row(['meeting_id' => 12, 'class_id' => '4', 'class_name' => 'Kelas B', 'status' => null]),
        ];
        $rows = AttendanceSummary::summarize(new \ArrayIterator($roster), 'month', '2028-02', '');
        $actual = [];
        foreach ($rows as $row) {
            $actual[$row->student->id.':'.$row->class_id] = [$row->class_name, $row->counts, $row->unrecorded, $row->total];
            self::assertSame($row->total, array_sum($row->counts) + $row->unrecorded);
        }
        self::assertSame([
            '7:3' => ['Kelas A', ['present' => 1, 'excused' => 0, 'sick' => 0, 'absent' => 0], 0, 1],
            '8:3' => ['Kelas A', ['present' => 0, 'excused' => 1, 'sick' => 0, 'absent' => 0], 0, 1],
            '7:4' => ['Kelas B', ['present' => 0, 'excused' => 0, 'sick' => 0, 'absent' => 0], 1, 1],
        ], $actual);

        $old = AttendanceSummary::summarize($roster, 'month', '2028-02', '3');
        self::assertSame(['3', '3'], array_column($old, 'class_id'));
        $new = AttendanceSummary::summarize($roster, 'month', '2028-02', 4);
        self::assertCount(1, $new);
        self::assertSame('7', $new[0]->student->id);
        self::assertSame([], AttendanceSummary::summarize($roster, 'month', '2028-02', '5'));
    }

    public function test_future_null_is_unrecorded_not_absent_and_empty_roster_generates_nothing(): void
    {
        $rows = AttendanceSummary::summarize([
            $this->row(['date' => '2099-12-01', 'status' => null]),
        ], 'month', '2099-12');
        self::assertCount(1, $rows);
        self::assertSame(['present' => 0, 'excused' => 0, 'sick' => 0, 'absent' => 0], $rows[0]->counts);
        self::assertSame(1, $rows[0]->unrecorded);
        self::assertSame(1, $rows[0]->total);
        self::assertSame([], AttendanceSummary::summarize([], 'day', '2099-12-01'));
    }

    public function test_duplicate_student_meeting_cannot_hide_behind_a_different_class_or_date(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('duplikat');
        AttendanceSummary::summarize([
            $this->row(),
            $this->row(['meeting_id' => '11', 'student_id' => '7', 'class_id' => 4, 'date' => '2028-03-01']),
        ], 'day', '2028-02-29', 3);
    }

    #[DataProvider('badFilters')]
    public function test_invalid_filters_are_rejected_even_without_rows(mixed $period, mixed $value, mixed $class): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSummary::summarize([], $period, $value, $class);
    }

    public static function badFilters(): iterable
    {
        yield 'unknown period' => ['week', '2028-02-29', null];
        yield 'day needs full date' => ['day', '2028-02', null];
        yield 'not a leap day' => ['day', '2027-02-29', null];
        yield 'not padded' => ['day', '2028-2-29', null];
        yield 'month with day' => ['month', '2028-02-01', null];
        yield 'month overflow' => ['month', '2028-13', null];
        yield 'not a string' => ['month', ['2028-02'], null];
        yield 'boolean class' => ['day', '2028-02-29', true];
        yield 'class with leading zero' => ['month', '2028-02', '03'];
    }

    #[DataProvider('badRows')]
    public function test_malformed_roster_rows_are_rejected(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSummary::summarize([$this->row($changes)], 'month', '2028-02');
    }

    public static function badRows(): iterable
    {
        yield 'unknown status even outside period' => [['status' => 'other', 'date' => '2028-03-01']];
        yield 'empty status is not null' => [['status' => '']];
        yield 'boolean status' => [['status' => false]];
        yield 'rolled date' => [['date' => '2028-02-30']];
        yield 'timezone not implicit on timestamp string' => [['date' => '2028-02-29 16:00:00']];
        yield 'no display name' => [['student_name' => ' ']];
        foreach (['class_id', 'meeting_id', 'student_id'] as $field) {
            foreach ([null, 0, -1, 1.0, true, '02', ' 2', '+2', '2e1', "2\n"] as $index => $id) {
                yield "$field #$index" => [[$field => $id]];
            }
        }
    }

    public function test_missing_status_is_not_invented_as_unrecorded(): void
    {
        $row = $this->row();
        unset($row['status']);
        $this->expectException(InvalidArgumentException::class);
        AttendanceSummary::summarize([$row], 'month', '2028-02');
    }

    public function test_conflicting_labels_in_one_group_are_not_silently_overwritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceSummary::summarize([
            $this->row(), $this->row(['meeting_id' => 12, 'class_name' => 'Nama berbeda']),
        ], 'month', '2028-02');
    }
}