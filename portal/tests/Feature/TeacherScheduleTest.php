<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Attendance\CreateSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class TeacherScheduleTest extends TestCase
{
    use DatabaseTransactions;

    private User $guru;
    private int $classId;
    private int $subjectId;
    private const TODAY = '2027-01-04'; // Senin, baru lewat tengah malam WITA.

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-03 16:05:00', 'UTC'));
        $this->guru = $this->teacher();
        $this->classId = $this->named('classes');
        $this->subjectId = $this->named('subjects', ['is_active' => true]);
        $this->assign($this->guru, $this->classId);
        $this->actingAs($this->guru, 'web');
    }

    private function teacher(): User
    {
        $user = User::create(['name' => 'Guru uji jadwal', 'email' => bin2hex(random_bytes(10)).'@example.test',
            'password' => bin2hex(random_bytes(24))]);
        DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-attendance']);
        return $user;
    }

    private function named(string $table, array $extra = []): int
    {
        return DB::table($table)->insertGetId(['name' => 'Uji jadwal '.bin2hex(random_bytes(8))] + $extra);
    }

    private function assign(User $guru, int $classId, string $start = self::TODAY, ?string $end = null): void
    {
        DB::table('teaching_assignments')->insert(['user_id' => $guru->id, 'class_id' => $classId, 'start_date' => $start, 'end_date' => $end]);
    }

    private function member(int $studentId, int $classId, string $start, ?string $end = null): void
    {
        DB::table('class_memberships')->insert(['student_id' => $studentId, 'class_id' => $classId, 'start_date' => $start, 'end_date' => $end]);
    }

    private function form(array $changes = []): array
    {
        return array_replace(['class_id' => (string) $this->classId, 'subject_id' => (string) $this->subjectId,
            'kind' => 'once', 'date' => self::TODAY, 'start_time' => '07:30', 'end_time' => '09:00', 'period' => '1-2'], $changes);
    }

    private function weekly(array $changes = []): array
    {
        return array_replace(['kind' => 'weekly', 'weekday' => '1', 'start_date' => self::TODAY, 'end_date' => '2027-01-18'], $changes);
    }

    private function store(array $changes = []): TestResponse
    {
        return $this->postJson(route('teacher.schedule.store'), $this->form($changes));
    }

    public function test_create_supplies_only_current_classes_and_offers_any_active_subject(): void
    {
        $future = $this->named('classes');
        $this->assign($this->guru, $future, '2027-01-05');
        $otherClass = $this->named('classes');
        $this->assign($this->teacher(), $otherClass);
        $otherSubject = $this->named('subjects', ['is_active' => true]);
        $inactive = $this->named('subjects', ['is_active' => false]);
        $this->get(route('teacher.schedule.create'))->assertOk()->assertViewIs('teacher.schedule')
            ->assertViewHas('guru', fn ($user) => $this->guru->is($user))
            ->assertViewHas('classes', fn ($rows) => $rows->pluck('id')->all() === [$this->classId])
            ->assertViewHas('subjects', fn ($rows) => $rows->contains('id', $this->subjectId)
                && $rows->contains('id', $otherSubject) && !$rows->contains('id', $inactive));
        $this->store(['class_id' => $otherClass])->assertUnprocessable()->assertJsonValidationErrors('class_id');
        $this->store(['subject_id' => $inactive])->assertUnprocessable()->assertJsonValidationErrors('subject_id');
        $this->assertDatabaseMissing('schedules', ['teacher_id' => $this->guru->id]);
        $this->store(['subject_id' => $otherSubject])->assertCreated();
    }

    public function test_once_uses_session_author_and_never_takes_roster_or_recorded_status_from_form(): void
    {
        $this->post(route('teacher.schedule.store'), $this->form(['teacher_id' => $this->teacher()->id,
            'recorded' => 1, 'version' => 10, 'student_id' => $this->named('students'), 'weekday' => ['abaikan'], 'start_date' => 'rusak']))
            ->assertRedirectToRoute('teacher.dashboard')->assertSessionHas('success')->assertSessionHasNoErrors();
        $slot = ['teacher_id' => $this->guru->id, 'class_id' => $this->classId, 'subject_id' => $this->subjectId,
            'date' => self::TODAY, 'start_time' => '07:30:00', 'end_time' => '09:00:00', 'period' => '1-2'];
        $this->assertDatabaseHas('schedules', $slot + ['kind' => 'once', 'weekday' => null, 'start_date' => self::TODAY, 'end_date' => self::TODAY]);
        $this->assertDatabaseHas('meetings', $slot + ['version' => 0, 'recorded' => false]);
        $meeting = DB::table('meetings')->where('teacher_id', $this->guru->id)->sole();
        $this->assertDatabaseMissing('meeting_rosters', ['meeting_id' => $meeting->id]);
    }

    public function test_weekly_materializes_inclusive_dates_and_freezes_membership_separately_for_each(): void
    {
        $other = $this->named('classes');
        $moves = $this->named('students');
        $joins = $this->named('students');
        $this->member($moves, $this->classId, self::TODAY, '2027-01-11');
        $this->member($moves, $other, '2027-01-12');
        $this->member($joins, $this->classId, '2027-01-11');
        $id = $this->store($this->weekly(['date' => ['abaikan']]))->assertCreated()->json('schedule_id');
        $this->assertDatabaseHas('schedules', ['id' => $id, 'kind' => 'weekly', 'date' => null, 'weekday' => 1,
            'start_date' => self::TODAY, 'end_date' => '2027-01-18']);
        $meetings = DB::table('meetings')->where('schedule_id', $id)->orderBy('date')->pluck('id', 'date');
        self::assertSame([self::TODAY, '2027-01-11', '2027-01-18'], $meetings->keys()->all());
        DB::table('class_memberships')->where('student_id', $joins)->where('class_id', $this->classId)->update(['start_date' => '2027-01-19']);
        $roster = fn ($day) => DB::table('meeting_rosters')->where('meeting_id', $meetings[$day])->orderBy('student_id')->pluck('student_id')->all();
        self::assertSame([$moves], $roster(self::TODAY));
        self::assertSame([$moves, $joins], $roster('2027-01-11'));
        self::assertSame([$joins], $roster('2027-01-18'));
    }

    public function test_assignment_must_cover_today_and_each_occurrence_but_may_be_renewed(): void
    {
        DB::table('teaching_assignments')->where('user_id', $this->guru->id)->update(['end_date' => self::TODAY]);
        $this->assign($this->guru, $this->classId, '2027-01-18');
        $this->store($this->weekly())->assertUnprocessable()->assertJsonValidationErrors('class_id'); // Lolos awal & akhir, gagal di tengah.
        $future = $this->named('classes');
        $this->assign($this->guru, $future, '2027-01-11');
        $this->store(['class_id' => $future, 'date' => '2027-01-11'])->assertUnprocessable()->assertJsonValidationErrors('class_id');
        $this->assertDatabaseMissing('meetings', ['teacher_id' => $this->guru->id]);
        $this->assertDatabaseMissing('schedules', ['teacher_id' => $this->guru->id]);
        $this->assign($this->guru, $this->classId, '2027-01-11', '2027-01-11');
        $this->store($this->weekly())->assertCreated();
    }

    public function test_teacher_or_class_conflict_is_rejected_but_adjacent_or_independent_slots_are_allowed(): void
    {
        $otherClass = $this->named('classes');
        $otherTeacher = $this->teacher();
        $this->assign($this->guru, $otherClass);
        $this->assign($otherTeacher, $this->classId);
        $this->assign($otherTeacher, $otherClass);
        $this->store()->assertCreated();
        $this->store()->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->store(['class_id' => $otherClass, 'start_time' => '08:59'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->store(['start_time' => '09:00', 'end_time' => '09:45'])->assertCreated();
        $this->store(['start_time' => '07:00', 'end_time' => '07:30'])->assertCreated();
        $this->actingAs($otherTeacher, 'web');
        $this->store(['start_time' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->store(['class_id' => $otherClass])->assertCreated();
        foreach (['meetings', 'schedules'] as $table) {
            self::assertSame(3, DB::table($table)->where('teacher_id', $this->guru->id)->count());
            self::assertSame(1, DB::table($table)->where('teacher_id', $otherTeacher->id)->count());
        }
    }

    public function test_a_conflict_on_the_last_date_leaves_no_partial_series_or_extra_roster(): void
    {
        $student = $this->named('students');
        $this->member($student, $this->classId, self::TODAY);
        $existing = $this->store(['date' => '2027-01-18'])->assertCreated()->json('schedule_id');
        $this->store($this->weekly())->assertUnprocessable()->assertJsonValidationErrors('start_time')->assertJsonPath('errors.start_time.0', 'Jadwal bentrok dengan pertemuan guru atau kelas pada 2027-01-18.');
        self::assertSame($existing, DB::table('schedules')->where('teacher_id', $this->guru->id)->sole()->id);
        $meeting = DB::table('meetings')->where('teacher_id', $this->guru->id)->sole();
        self::assertSame($existing, $meeting->schedule_id);
        self::assertSame($meeting->id, DB::table('meeting_rosters')->where('student_id', $student)->sole()->meeting_id);
    }

    public function test_bad_form_only_flashes_safe_scalar_fields_and_displays_escaped_input(): void
    {
        $this->post(route('teacher.schedule.store'), $this->form(['class_id' => ['nested'], 'subject_id' => '1e0',
            'period' => '<label>','date' => '2027-02-29', 'password' => 'tidak-untuk-flash', 'teacher_id' => 123,
            'weekday' => '7', '_token' => 'bukan-data-form']))->assertRedirectToRoute('teacher.schedule.create')
            ->assertSessionHasErrors(['class_id', 'subject_id', 'date'])->assertSessionMissing('success');
        $old = session()->getOldInput();
        self::assertSame('<label>', $old['period']);
        foreach (['class_id', 'password', 'teacher_id', 'weekday', '_token'] as $key) {
            self::assertArrayNotHasKey($key, $old);
        }
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('teacher.schedule.create'))->assertOk()
            ->assertSeeText('Pilih kelas yang ditugaskan kepada Anda.')->assertSee('&lt;label&gt;', false);
        $input = $this->form();
        unset($input['class_id']);
        $this->postJson(route('teacher.schedule.store', ['class_id' => $this->classId]), $input)
            ->assertUnprocessable()->assertJsonValidationErrors('class_id');
        foreach ([true, 1.5, '1tail', '999999999999999999999999'] as $bad) {
            $this->store(['class_id' => $bad, 'subject_id' => $bad])->assertUnprocessable()->assertJsonValidationErrors(['class_id', 'subject_id']);
        }
        $this->assertDatabaseMissing('schedules', ['teacher_id' => $this->guru->id]);
    }

    public function test_batch_limit_is_explicit_and_never_silently_truncates(): void
    {
        $response = $this->store($this->weekly(['end_date' => '9999-12-31']));
        $response->assertUnprocessable()->assertJsonValidationErrors('end_date');
        self::assertStringContainsString((string) CreateSchedule::MAX_MEETINGS, $response->json('errors.end_date.0'));
        $this->assertDatabaseMissing('schedules', ['teacher_id' => $this->guru->id]);
        $this->assertDatabaseMissing('meetings', ['teacher_id' => $this->guru->id]);
        $last = Carbon::parse(self::TODAY)->addWeeks(CreateSchedule::MAX_MEETINGS - 1)->toDateString();
        $id = $this->store($this->weekly(['end_date' => $last]))->assertCreated()->json('schedule_id');
        self::assertSame(CreateSchedule::MAX_MEETINGS, DB::table('meetings')->where('schedule_id', $id)->count());
    }
}