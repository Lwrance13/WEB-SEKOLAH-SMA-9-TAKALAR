<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Attendance\ReportExporter;
use App\Attendance\TeacherReport;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

final class AttendanceReportTest extends TestCase
{
    use DatabaseTransactions;

    private const TODAY = '2028-03-01';
    private const PREVIOUS = '2028-02-29';
    private const NOTE = 'Catatan privat fiktif, bukan isi rekap';
    private User $guru;
    private int $classId;
    private int $subjectId;
    private int $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2028-02-29 16:00:00', 'UTC')); // Tepat 1 Maret, 00:00 WITA.
        $this->guru = $this->teacher();
        $this->classId = DB::table('classes')->insertGetId(['name' => 'Kelas Anggrek']);
        $this->subjectId = DB::table('subjects')->insertGetId(['name' => 'Mapel fiktif']);
        $this->student = DB::table('students')->insertGetId(['name' => 'Siswa Anggrek']);
        $this->assign($this->guru, $this->classId);
    }

    private function teacher(): User
    {
        $user = User::create(['name' => 'Guru uji rekap', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-attendance']);

        return $user;
    }

    private function assign(User $user, int $class, string $start = '2028-01-01', ?string $end = null): void
    {
        DB::table('teaching_assignments')->insert(['user_id' => $user->id, 'class_id' => $class, 'start_date' => $start, 'end_date' => $end]);
    }

    /** Peserta berasal dari snapshot: kunci = student_id, nilai null = belum ada baris attendance_records. */
    private function meeting(string $date, array $roster, int $hour = 8, ?int $class = null, ?User $teacher = null): int
    {
        $teacher ??= $this->guru;
        $slot = ['date' => $date, 'class_id' => $class ?? $this->classId, 'teacher_id' => $teacher->id, 'subject_id' => $this->subjectId,
            'start_time' => sprintf('%02d:00', $hour), 'end_time' => sprintf('%02d:45', $hour), 'period' => '1'];
        $schedule = DB::table('schedules')->insertGetId($slot + ['kind' => 'once', 'start_date' => $date, 'end_date' => $date]);
        $recorded = $roster !== [] && !in_array(null, $roster, true);
        $id = DB::table('meetings')->insertGetId($slot + ['schedule_id' => $schedule, 'recorded' => $recorded, 'version' => (int) $recorded]);
        foreach ($roster as $student => $status) {
            $pair = ['meeting_id' => $id, 'student_id' => $student];
            DB::table('meeting_rosters')->insert($pair);
            if ($status !== null) {
                DB::table('attendance_records')->insert($pair + ['status' => $status, 'note' => self::NOTE, 'recorded_by' => $teacher->id]);
            }
        }

        return $id;
    }

    private function report(array $filters = []): array
    {
        return app(TeacherReport::class)->forRequest($this->guru, $filters);
    }

    private function assertCounts(object $row, int $present = 0, int $excused = 0, int $sick = 0, int $absent = 0, int $unrecorded = 0): void
    {
        self::assertSame(compact('present', 'excused', 'sick', 'absent'), $row->counts);
        self::assertSame($unrecorded, $row->unrecorded);
        self::assertSame(array_sum($row->counts) + $row->unrecorded, $row->total);
    }

    public function test_private_view_counts_each_student_meeting_pair_and_does_not_expose_notes(): void
    {
        $other = DB::table('students')->insertGetId(['name' => 'Siswa Bakung']);
        // Urutan insert sengaja bukan urutan jam. Dua siswa dalam satu sesi menguji kedua kunci JOIN.
        $second = $this->meeting(self::PREVIOUS, [$this->student => 'sick', $other => 'absent'], 10);
        $first = $this->meeting(self::PREVIOUS, [$this->student => 'present', $other => 'excused']);
        $url = route('teacher.report', ['date' => self::PREVIOUS, 'class_id' => $this->classId]);
        $this->get($url)->assertRedirectToRoute('teacher.login')->assertDontSeeText('Siswa Anggrek');
        $response = $this->actingAs($this->guru, 'web')->get($url)->assertOk()->assertViewIs('teacher.report')
            ->assertViewHas('guru', fn ($guru) => $guru->id === $this->guru->id && $guru->email === $this->guru->email)
            ->assertSeeText('2 pertemuan terjadwal; 2 sudah dicatat')->assertSeeText('Siswa Anggrek')
            ->assertSeeText('Siswa Bakung')->assertDontSee(self::NOTE);
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(['period' => 'day', 'date' => self::PREVIOUS, 'month' => '2028-03', 'class_id' => (string) $this->classId], $response->viewData('filters'));
        self::assertSame([$this->classId], $response->viewData('classes')->pluck('id')->all());
        $meetings = $response->viewData('meetings');
        self::assertInstanceOf(Collection::class, $meetings);
        self::assertSame([$first, $second], $meetings->pluck('id')->all());
        $m = $meetings->first();
        self::assertInstanceOf(Carbon::class, $m->date);
        self::assertSame(['2028-02-29 Asia/Makassar', '08:00', '08:45', 'Mapel fiktif', 'Kelas Anggrek', true],
            [$m->date->format('Y-m-d e'), $m->start, $m->end, $m->subject, $m->class_name, $m->recorded]);
        $rows = $response->viewData('rows');
        self::assertInstanceOf(Collection::class, $rows);
        self::assertCount(2, $rows);
        $this->assertCounts($rows->firstWhere('student.id', (string) $this->student), present: 1, sick: 1);
        $this->assertCounts($rows->firstWhere('student.id', (string) $other), excused: 1, absent: 1);
        self::assertStringNotContainsString(self::NOTE, $rows->toJson());
    }

    public function test_defaults_follow_wita_midnight_and_month_includes_unrecorded_future_rosters(): void
    {
        $past = $this->meeting(self::PREVIOUS, [$this->student => null]);
        $today = $this->meeting(self::TODAY, [$this->student => null]);
        $lastDay = $this->meeting('2028-03-31', [$this->student => null]);
        $this->meeting('2028-04-01', [$this->student => null]);

        $this->travelTo(Carbon::parse('2028-02-29 15:59:59', 'UTC'));
        $feb = $this->report();
        self::assertSame(['period' => 'day', 'date' => self::PREVIOUS, 'month' => '2028-02', 'class_id' => ''], $feb['filters']);
        self::assertSame([$past], $feb['meetings']->pluck('id')->all());
        $this->assertCounts($feb['rows']->sole(), unrecorded: 1);
        $this->travel(1)->second();
        $day = $this->report();
        self::assertSame(['period' => 'day', 'date' => self::TODAY, 'month' => '2028-03', 'class_id' => ''], $day['filters']);
        self::assertSame([$today], $day['meetings']->pluck('id')->all());
        $this->assertCounts($day['rows']->sole(), unrecorded: 1);
        $month = $this->report(['period' => 'month']);
        self::assertSame([$today, $lastDay], $month['meetings']->pluck('id')->all());
        self::assertSame([false, false], $month['meetings']->pluck('recorded')->all());
        $this->assertCounts($month['rows']->sole(), unrecorded: 2);
        $this->actingAs($this->guru, 'web')->get(route('teacher.report', ['period' => 'month', 'month' => '2028-04']))->assertOk()
            ->assertSeeText('1 pertemuan terjadwal; 0 sudah dicatat')->assertSeeText('Belum dicatat');
    }

    public function test_class_move_does_not_rewrite_old_rosters_or_add_new_students_to_past_meetings(): void
    {
        $b = DB::table('classes')->insertGetId(['name' => 'Kelas Bakung']);
        $this->assign($this->guru, $b);
        $membership = DB::table('class_memberships')->insertGetId(['class_id' => $this->classId, 'student_id' => $this->student, 'start_date' => '2028-02-01']);
        $old = $this->meeting('2028-02-10', [$this->student => 'present']);
        $filters = ['period' => 'month', 'month' => '2028-02', 'class_id' => (string) $this->classId];
        $before = $this->report($filters)['rows']->toJson();
        DB::table('class_memberships')->where('id', $membership)->update(['end_date' => '2028-02-14']);
        $late = DB::table('students')->insertGetId(['name' => 'Siswa baru tanpa roster']);
        DB::table('class_memberships')->insert([
            ['class_id' => $b, 'student_id' => $this->student, 'start_date' => '2028-02-15'],
            ['class_id' => $this->classId, 'student_id' => $late, 'start_date' => '2028-02-15'],
        ]);
        $new = $this->meeting(self::PREVIOUS, [$this->student => 'sick'], class: $b);
        $after = $this->report($filters);
        self::assertSame($before, $after['rows']->toJson());
        self::assertSame([$old], $after['meetings']->pluck('id')->all());
        self::assertSame('Kelas Anggrek', $after['rows']->sole()->class_name);
        $this->assertCounts($after['rows']->sole(), present: 1);
        $both = $this->report(['period' => 'month', 'month' => '2028-02', 'class_id' => '']);
        self::assertSame([$old, $new], $both['meetings']->pluck('id')->all());
        self::assertCount(2, $both['rows']);
        self::assertSame([(string) $this->student], $both['rows']->pluck('student.id')->unique()->values()->all());
        $this->assertCounts($both['rows']->firstWhere('class_id', (string) $b), sick: 1);
    }

    public function test_meeting_without_roster_counts_only_in_the_heading_and_empty_period_has_no_rows(): void
    {
        $id = $this->meeting(self::TODAY, []);
        $url = route('teacher.report');
        $this->actingAs($this->guru, 'web')->get($url)->assertOk()->assertSeeText('1 pertemuan terjadwal; 0 sudah dicatat')
            ->assertViewHas('meetings', fn ($ms) => $ms->pluck('id')->all() === [$id])->assertViewHas('rows', fn ($rs) => $rs->isEmpty())
            ->assertSeeText('Belum ada data untuk periode ini')->assertDontSeeText('Ekspor Excel');
        $this->get(route('teacher.report', ['date' => '2028-03-02']))->assertOk()->assertViewHas('meetings', fn ($ms) => $ms->isEmpty())
            ->assertViewHas('rows', fn ($rs) => $rs->isEmpty())->assertSeeText('0 pertemuan terjadwal');
    }

    public function test_partial_record_is_unrecorded_on_screen_and_in_the_downloaded_workbook(): void
    {
        $name = '=1+1'; // Nama sintetis harus tetap sel teks, bukan formula.
        DB::table('students')->where('id', $this->student)->update(['name' => $name]);
        $this->meeting(self::TODAY, [$this->student => 'present']);
        $unfinished = $this->meeting(self::TODAY, [$this->student => null], 10);
        DB::table('attendance_records')->insert(['meeting_id' => $unfinished, 'student_id' => $this->student,
            'status' => 'absent', 'note' => self::NOTE, 'recorded_by' => $this->guru->id]);

        $filters = ['date' => self::TODAY, 'class_id' => $this->classId];
        $page = $this->actingAs($this->guru, 'web')->get(route('teacher.report', $filters))->assertOk()
            ->assertSeeText('2 pertemuan terjadwal; 1 sudah dicatat');
        $row = $page->viewData('rows')->sole();
        $this->assertCounts($row, present: 1, unrecorded: 1);

        $download = $this->get(route('teacher.export', ['format' => 'xlsx'] + $filters))->assertOk()
            ->assertDownload('rekap-kehadiran.xlsx')->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertTrue($download->headers->hasCacheControlDirective('no-store'));
        $path = storage_path('app/private/test-rekap-'.bin2hex(random_bytes(16)).'.xlsx');
        try {
            self::assertNotFalse(file_put_contents($path, $download->getContent()));
            $book = (new Xlsx())->load($path);
            $sheet = $book->getSheetByName('Rekap');
            self::assertSame(2, $sheet->getHighestDataRow());
            self::assertSame('H', $sheet->getHighestDataColumn());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
            self::assertSame([[$row->student->name, $row->class_name, ...array_values($row->counts), $row->unrecorded, $row->total]],
                $sheet->rangeToArray('A2:H2', null, false, false));
            $info = $book->getSheetByName('Ringkasan');
            self::assertSame([['Kelas Anggrek'], [2], [1]], $info->rangeToArray('B2:B4', null, false, false));
        } finally {
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_export_rejects_foreign_classes_bad_filters_and_unknown_formats_before_rendering(): void
    {
        $foreign = DB::table('classes')->insertGetId(['name' => 'Kelas privat ekspor']);
        $this->assign($this->teacher(), $foreign);
        $this->mock(ReportExporter::class)->shouldNotReceive('render');
        $this->actingAs($this->guru, 'web');
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get(route('teacher.export', ['format' => $format, 'class_id' => $foreign]))
                ->assertNotFound()->assertHeaderMissing('Content-Disposition')->assertDontSeeText('Kelas privat ekspor');
            $this->get(route('teacher.export', ['format' => $format, 'date' => '2028-02-30']))
                ->assertUnprocessable()->assertHeaderMissing('Content-Disposition');
        }
        $this->get(route('teacher.export', ['format' => 'csv']))->assertNotFound()->assertHeaderMissing('Content-Disposition');
    }

    public function test_export_failure_is_private_and_never_looks_like_a_download(): void
    {
        $this->mock(ReportExporter::class)->shouldReceive('render')->once()->andThrow(new \RuntimeException(self::NOTE));
        $response = $this->actingAs($this->guru, 'web')->get(route('teacher.export', ['format' => 'pdf']))
            ->assertServiceUnavailable()->assertHeaderMissing('Content-Disposition')->assertDontSee(self::NOTE)
            ->assertSeeText('Ekspor rekap gagal');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_empty_pdf_download_removes_its_private_work_directory(): void
    {
        // Isolasi storage tes agar tidak membaca atau menghapus berkas ekspor milik proses lain.
        $original = storage_path();
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'capstone-pdf-'.bin2hex(random_bytes(16));
        $private = $root.'/app/private';
        try {
            self::assertTrue(mkdir($private, 0700, true));
            $this->app->useStoragePath($root);
            $response = $this->actingAs($this->guru, 'web')->get(route('teacher.export', ['format' => 'pdf']))
                ->assertOk()->assertDownload('rekap-kehadiran.pdf')->assertHeader('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF-', $response->getContent());
            self::assertStringEndsWith('%%EOF', rtrim($response->getContent()));
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertSame(['.', '..'], scandir($private));
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($root);
        }
    }

    public function test_foreign_classes_meetings_and_revoked_permissions_never_become_report_data(): void
    {
        $other = $this->teacher();
        $foreign = DB::table('classes')->insertGetId(['name' => 'Kelas privat guru lain']);
        $otherStudent = DB::table('students')->insertGetId(['name' => 'Siswa privat guru lain']);
        $this->assign($other, $foreign);
        $this->assign($other, $this->classId);
        $this->meeting(self::TODAY, [$otherStudent => null], class: $foreign, teacher: $other);
        $this->meeting(self::TODAY, [$otherStudent => null], 11, teacher: $other);
        $own = $this->meeting(self::TODAY, [$this->student => null]);
        $this->actingAs($this->guru, 'web');
        foreach ([[], ['class_id' => ''], ['class_id' => $this->classId], ['period' => 'month']] as $filters) {
            $this->get(route('teacher.report', $filters))->assertOk()->assertViewHas('meetings', fn ($ms) => $ms->pluck('id')->all() === [$own])
                ->assertSeeText('Siswa Anggrek')->assertDontSeeText('Siswa privat guru lain')->assertDontSeeText('Kelas privat guru lain');
        }
        DB::enableQueryLog();
        try {
            $this->get(route('teacher.report', ['class_id' => $foreign]))->assertNotFound()->assertDontSeeText('Siswa privat guru lain');
            self::assertDoesNotMatchRegularExpression('/\b(meetings|meeting_rosters|attendance_records)\b/i', implode(' ', array_column(DB::getQueryLog(), 'query')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        DB::table('teaching_assignments')->where('user_id', $this->guru->id)->delete();
        $this->get(route('teacher.report'))->assertOk()->assertViewHas('classes', fn ($cs) => $cs->isEmpty())
            ->assertViewHas('meetings', fn ($ms) => $ms->isEmpty())->assertViewHas('rows', fn ($rs) => $rs->isEmpty());
        $this->get(route('teacher.report', ['class_id' => $this->classId]))->assertNotFound();
        $this->assign($this->guru, $this->classId);
        DB::table('user_permissions')->where(['user_id' => $this->guru->id, 'permission' => 'manage-attendance'])->delete();
        $this->get(route('teacher.report'))->assertForbidden()->assertDontSeeText('Siswa Anggrek');
        // Ekspor memanggil layanan langsung, jadi izin tidak boleh hanya diperiksa oleh middleware rute.
        $this->expectException(AuthorizationException::class);
        $this->report();
    }

    public function test_report_query_count_does_not_grow_with_the_roster_or_number_of_meetings(): void
    {
        $countQueries = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $this->report();

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };

        $this->meeting(self::TODAY, [$this->student => null]);
        $one = $countQueries();
        self::assertGreaterThan(0, $one);
        $another = DB::table('students')->insertGetId(['name' => 'Siswa tambahan']);
        foreach ([9, 10, 11] as $hour) {
            $this->meeting(self::TODAY, [$this->student => null, $another => null], $hour);
        }
        self::assertSame($one, $countQueries());
    }

    public function test_monthly_filter_allows_partial_assignment_without_opening_days_outside_it(): void
    {
        $class = DB::table('classes')->insertGetId(['name' => 'Kelas penugasan singkat']);
        $this->assign($this->guru, $class, '2028-02-10', '2028-02-15');
        $this->assign($this->guru, $class, self::TODAY);
        $allowed = $this->meeting('2028-02-15', [$this->student => 'present'], class: $class);
        $this->meeting('2028-02-16', [$this->student => 'absent'], class: $class);
        $result = $this->report(['class_id' => $class, 'period' => 'month', 'month' => '2028-02']);
        self::assertSame([$allowed], $result['meetings']->pluck('id')->all());
        $this->assertCounts($result['rows']->sole(), present: 1);
        $this->actingAs($this->guru, 'web')->get(route('teacher.report', ['date' => '2028-02-16', 'class_id' => $class]))->assertNotFound();
    }

    public function test_malformed_filters_including_the_inactive_date_field_are_not_treated_as_all(): void
    {
        $this->meeting(self::TODAY, [$this->student => null]);
        $this->actingAs($this->guru, 'web');
        foreach ([['period' => 'week'], ['period' => ''], ['period' => ['day']], ['date' => ''], ['date' => '2027-02-29'],
            ['date' => '2028-3-01'], ['date' => [self::TODAY]], ['date' => self::TODAY.'T00:00Z'], ['month' => '2028-00'],
            ['month' => '2028-13'], ['month' => '2028-3'], ['month' => '2028-03-01'], ['month' => ['2028-03']],
            ['period' => 'month', 'date' => '2028-02-30'], ['class_id' => '01'], ['class_id' => [$this->classId]],
            ['class_id' => '1e2'], ['class_id' => '0'], ['teacher_id' => $this->guru->id]] as $filter) {
            $this->get(route('teacher.report', $filter))->assertUnprocessable()->assertDontSeeText('Siswa Anggrek');
        }
    }
}