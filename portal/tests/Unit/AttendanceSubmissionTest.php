<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Attendance\AttendanceSubmission;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class AttendanceSubmissionTest extends TestCase
{
    private const FORM = ['version' => '0', 'attendance' => [7 => ['status' => 'present']]];

    public function test_parsed_blade_form_returns_only_complete_records_in_roster_order(): void
    {
        parse_str('_method=PUT&_token=demo&version=0&attendance[9][status]=absent&attendance[9][note]=0'
            .'&attendance[S-A][status]=sick&attendance[S-A][note]='
            .'&attendance[7][status]=present&attendance[7][note]=+Latihan+'
            .'&attendance[8][status]=excused', $form);
        $form += ['recorded' => true, 'teacher_id' => 999, 'send' => true, 'reason' => 'Bukan koreksi'];

        self::assertSame([
            'ok' => true, 'version' => 0, 'reason' => null,
            'records' => [
                ['student_id' => '7', 'status' => 'present', 'note' => 'Latihan'],
                ['student_id' => '8', 'status' => 'excused', 'note' => null],
                ['student_id' => 'S-A', 'status' => 'sick', 'note' => null],
                ['student_id' => '9', 'status' => 'absent', 'note' => '0'],
            ],
        ], AttendanceSubmission::validate($form, ['7', 8, 'S-A', '9'], 0, false));
    }

    public function test_list_and_keyed_rows_are_equivalent_even_for_large_string_ids(): void
    {
        $large = PHP_INT_MAX.'0';
        $ids = ['S-01', $large];
        $keyed = ['version' => 4, 'attendance' => [$large => ['status' => 'sick'], 'S-01' => ['status' => 'present']]];
        $list = ['version' => '4', 'attendance' => [
            ['student_id' => $large, 'status' => 'sick', 'note' => null],
            ['student_id' => 'S-01', 'status' => 'present'],
        ]];

        $result = AttendanceSubmission::validate($keyed, $ids, 4, false);
        self::assertTrue($result['ok']);
        self::assertSame($ids, array_column($result['records'], 'student_id'));
        self::assertSame($result, AttendanceSubmission::validate($list, $ids, 4, false));
    }

    public function test_correction_accepts_unicode_limits_and_keeps_version_for_atomic_save(): void
    {
        $note = str_repeat('é', 250);
        $reason = str_repeat('語', 500);
        $form = ['version' => (string) PHP_INT_MAX, 'recorded' => false, 'reason' => $reason,
            'attendance' => [7 => ['status' => 'sick', 'note' => $note]]];

        self::assertSame([
            'ok' => true, 'version' => PHP_INT_MAX, 'reason' => $reason,
            'records' => [['student_id' => '7', 'status' => 'sick', 'note' => $note]],
        ], AttendanceSubmission::validate($form, ['7'], PHP_INT_MAX, true));
    }

    public function test_rejected_late_row_leaves_inputs_untouched_and_returns_no_partial_records(): void
    {
        $ids = [7, 8];
        $form = self::FORM;
        $form['attendance'][7]['note'] = '  Tidak berubah  ';
        $form['attendance'][8] = ['status' => 'absent', 'note' => []];
        $original = $form;

        $this->assertFailure(AttendanceSubmission::validate($form, $ids, 0, false), 'validation', 'attendance.8.note');
        self::assertSame($original, $form);
        self::assertSame([7, 8], $ids);
    }

    #[DataProvider('badRosters')]
    public function test_invalid_server_roster_fails_closed(mixed $ids): void
    {
        $this->assertFailure(AttendanceSubmission::validate(self::FORM, $ids, 0, false), 'context', 'attendance');
    }

    public static function badRosters(): iterable
    {
        yield 'kosong' => [[]];
        yield 'bukan array' => [null];
        yield 'duplikat lintas tipe' => [[7, '7']];
        yield 'alias numerik' => [[7, '07']];
        yield 'ID bukan skalar' => [[new stdClass()]];
        yield 'ID pecahan' => [[7.5]];
        yield 'ID kosong' => [['']];
    }

    #[DataProvider('badRows')]
    public function test_roster_identity_and_row_shape_are_validated(mixed $rows, string $field): void
    {
        $this->assertFailure(AttendanceSubmission::validate(['version' => 0, 'attendance' => $rows], [7, 'S-A'], 0, false), 'validation', $field);
    }

    public static function badRows(): iterable
    {
        $row = ['status' => 'present'];
        $two = [7 => $row, 'S-A' => $row];
        yield 'kosong' => [[], 'attendance'];
        yield 'bukan array' => ['present', 'attendance'];
        yield 'kurang' => [[7 => $row], 'attendance.S-A.status'];
        yield 'lebih' => [$two + [8 => $row], 'attendance'];
        yield 'jumlah benar tetapi siswa salah' => [[7 => $row, 's-a' => $row], 'attendance'];
        foreach (['07', '+7', '7.0', '7e0', ' 7'] as $alias) {
            yield 'alias '.$alias => [$two + [$alias => $row], 'attendance'];
        }
        yield 'baris bukan array' => [[7 => $row, 'S-A' => new stdClass()], 'attendance'];
        yield 'dua sumber ID' => [[7 => ['student_id' => 'S-A'] + $row, 'S-A' => $row], 'attendance'];
        yield 'ID berulang sebelum keyBy' => [[['student_id' => 7] + $row, ['student_id' => '7'] + $row], 'attendance'];
        yield 'ID dalam list bukan skalar' => [[['student_id' => []] + $row], 'attendance'];
        yield 'nama kunci ID keliru' => [[['id' => 7] + $row], 'attendance'];
        yield 'ID hilang dalam list' => [[['student_id' => 7] + $row, $row], 'attendance'];
    }

    #[DataProvider('badFields')]
    public function test_invalid_status_or_note_returns_blade_field_error(array $row, string $field): void
    {
        $form = ['attendance' => [7 => $row]] + self::FORM;
        $this->assertFailure(AttendanceSubmission::validate($form, [7], 0, false), 'validation', 'attendance.7.'.$field);
    }

    public static function badFields(): iterable
    {
        yield 'status hilang' => [[], 'status'];
        foreach ([null, '', 'present ', 'Hadir', 'late', false, 1, [], new stdClass()] as $status) {
            yield [['status' => $status], 'status'];
        }
        foreach ([false, 0, 1.5, [], new stdClass(), "\xFF", str_repeat('é', 251)] as $note) {
            yield [['status' => 'sick', 'note' => $note], 'note'];
        }
    }

    #[DataProvider('badReasons')]
    public function test_only_a_recorded_meeting_requires_a_valid_reason(mixed $reason): void
    {
        $form = self::FORM + ['reason' => $reason, 'recorded' => false];
        $this->assertFailure(AttendanceSubmission::validate($form, [7], 0, true), 'validation', 'reason');
        $initial = AttendanceSubmission::validate($form, [7], 0, false);
        self::assertTrue($initial['ok']);
        self::assertNull($initial['reason']);
    }

    public static function badReasons(): iterable
    {
        foreach ([null, '', " \t\r\n", "\u{00A0}", 0, false, [], new stdClass(), str_repeat('語', 501)] as $value) {
            yield [$value];
        }
    }

    public function test_missing_required_fields_have_distinct_errors(): void
    {
        $this->assertFailure(AttendanceSubmission::validate(new stdClass(), [7], 0, false), 'validation', 'attendance');
        $this->assertFailure(AttendanceSubmission::validate(['attendance' => []], [7], 0, false), 'validation', 'version');
        $this->assertFailure(AttendanceSubmission::validate(['version' => 0], [7], 0, false), 'validation', 'attendance');
        $this->assertFailure(AttendanceSubmission::validate(self::FORM, [7], 0, true), 'validation', 'reason');
    }

    #[DataProvider('badVersions')]
    public function test_noncanonical_version_is_validation_error_not_conflict(mixed $version): void
    {
        $form = ['version' => $version] + self::FORM;
        $this->assertFailure(AttendanceSubmission::validate($form, [7], 0, false), 'validation', 'version');
    }

    public static function badVersions(): iterable
    {
        foreach ([null, false, [], new stdClass(), -1, '-1', '+0', '00', ' 0', "0\n", '0e0', '0.0', 0.0, ''] as $version) {
            yield [$version];
        }
    }

    public function test_stale_future_and_overflowing_canonical_versions_are_conflicts(): void
    {
        $edited = self::FORM + ['reason' => 'Memperbaiki catatan'];
        $this->assertFailure(AttendanceSubmission::validate($edited, [7], 1, true), 'conflict', 'version');
        $this->assertFailure(AttendanceSubmission::validate(['version' => '1'] + self::FORM, [7], 0, false), 'conflict', 'version');
        $this->assertFailure(AttendanceSubmission::validate(['version' => PHP_INT_MAX.'0'] + $edited, [7], PHP_INT_MAX, true), 'conflict', 'version');
    }

    public function test_invalid_meeting_context_is_not_a_client_conflict(): void
    {
        $this->assertFailure(AttendanceSubmission::validate(self::FORM, [7], -1, false), 'context', 'version');
        $this->assertFailure(AttendanceSubmission::validate(self::FORM, [7], 0, 'false'), 'context', 'version');
    }

    private function assertFailure(array $result, string $category, string $field): void
    {
        self::assertFalse($result['ok']);
        self::assertSame($category, $result['category']);
        self::assertArrayNotHasKey('records', $result);
        self::assertArrayHasKey($field, $result['errors']);
        self::assertIsString($result['errors'][$field]);
        self::assertNotSame('', $result['errors'][$field]);
    }
}