<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class TeacherAttendanceTest extends TestCase
{
    use DatabaseTransactions;

    private const DAY = '2027-01-05';
    private User $guru;
    private int $classId;
    private int $subjectId;
    private int $id;
    private int $a;
    private int $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::DAY.' 08:15', 'Asia/Makassar'));
        $this->guru = $this->teacher();
        $this->classId = DB::table('classes')->insertGetId(['name' => 'Kelas uji absensi']);
        $this->subjectId = DB::table('subjects')->insertGetId(['name' => 'Mapel uji', 'is_active' => true]);
        $this->assign($this->guru);
        $this->a = DB::table('students')->insertGetId(['name' => 'Anggrek fiktif']);
        $this->b = DB::table('students')->insertGetId(['name' => 'Bakung fiktif']);
        $this->id = $this->meeting();
        $this->actingAs($this->guru, 'web');
    }

    private function teacher(): User
    {
        $user = User::create(['name' => 'Guru uji absensi', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-attendance']);

        return $user;
    }

    private function assign(User $user): void
    {
        DB::table('teaching_assignments')->insert(['user_id' => $user->id, 'class_id' => $this->classId, 'start_date' => self::DAY]);
    }

    private function meeting(string $date = self::DAY, string $start = '08:00', ?array $ids = null): int
    {
        $slot = ['teacher_id' => $this->guru->id, 'class_id' => $this->classId, 'subject_id' => $this->subjectId,
            'date' => $date, 'start_time' => $start, 'end_time' => '09:00', 'period' => '1–2'];
        $schedule = DB::table('schedules')->insertGetId($slot + ['kind' => 'once', 'start_date' => $date, 'end_date' => $date]);
        $id = DB::table('meetings')->insertGetId($slot + ['schedule_id' => $schedule]);
        foreach ($ids ?? [$this->a, $this->b] as $student) {
            DB::table('meeting_rosters')->insert(['meeting_id' => $id, 'student_id' => $student]);
        }

        return $id;
    }

    private function form(int $version = 0): array
    {
        return ['version' => (string) $version, 'attendance' => [$this->a => ['status' => 'present'],
            $this->b => ['status' => 'absent', 'note' => 'Catatan awal']]];
    }

    private function url(?int $id = null): string
    {
        return route('teacher.attendance', $id ?? $this->id);
    }

    private function state(?int $id = null): array
    {
        $id ??= $this->id;
        $state = ['meeting' => (array) DB::table('meetings')->find($id)];
        foreach (['meeting_rosters', 'attendance_records', 'attendance_corrections'] as $table) {
            $state[$table] = DB::table($table)->where('meeting_id', $id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    public function test_get_reads_only_the_snapshot_not_current_membership_and_does_not_create_records(): void
    {
        $late = DB::table('students')->insertGetId(['name' => 'Siswa baru di luar roster']);
        DB::table('class_memberships')->insert(['student_id' => $late, 'class_id' => $this->classId, 'start_date' => self::DAY]);
        $before = $this->state();
        $this->get($this->url())->assertOk()->assertViewIs('teacher.attendance')
            ->assertViewHas('guru', fn ($user) => $user->email === $this->guru->email)
            ->assertViewHas('meeting', fn ($m) => $m->version === 0 && !$m->recorded && $m->date instanceof Carbon && $m->start === '08:00')
            ->assertViewHas('students', fn ($rows) => $rows->pluck('id')->all() === [$this->a, $this->b] && array_keys((array) $rows->first()) === ['id', 'name'])
            ->assertViewHas('records', fn ($rows) => $rows->isEmpty())->assertViewHas('history', fn ($rows) => $rows->isEmpty())
            ->assertSeeText('Anggrek fiktif')->assertSeeText('Bakung fiktif')->assertDontSeeText('Siswa baru di luar roster')
            ->assertDontSee('value="present" selected', false);
        self::assertSame($before, $this->state());
    }

    public function test_only_assigned_teacher_can_read_or_write_and_revocation_applies_after_opening_form(): void
    {
        $before = $this->state();
        $other = $this->teacher();
        $this->assign($other); // Bahkan izin dan kelas yang sama tidak memberi akses ke pertemuan guru lain.
        $this->actingAs($other, 'web');
        $this->get($this->url())->assertNotFound()->assertDontSeeText('Anggrek fiktif');
        $this->putJson($this->url(), $this->form() + ['teacher_id' => $this->guru->id])->assertNotFound();
        $this->actingAs($this->guru, 'web')->get($this->url())->assertOk();
        DB::table('teaching_assignments')->where('user_id', $this->guru->id)->delete();
        $this->put($this->url(), $this->form())->assertNotFound()->assertDontSeeText('Anggrek fiktif');
        $this->get($this->url())->assertNotFound();
        $this->assign($this->guru);
        DB::table('user_permissions')->where('user_id', $this->guru->id)->delete();
        $this->get($this->url())->assertForbidden();
        $this->putJson($this->url(), $this->form())->assertForbidden();
        self::assertSame($before, $this->state());
    }

    public function test_initial_recording_and_corrections_audit_only_real_changes_with_session_actor(): void
    {
        Notification::fake();
        $foreign = $this->teacher();
        $assertKey = ['meeting_id' => $this->id, 'student_id' => $this->b];
        $spoof = ['meeting_id' => 0, 'actor_id' => $foreign->id, 'recorded_by' => $foreign->id, 'send' => true, 'recorded' => false];
        $this->put(route('teacher.attendance.save', $this->id), $this->form() + $spoof + ['reason' => 'Bukan koreksi'])
            ->assertRedirectToRoute('teacher.attendance', $this->id)->assertSessionHas('success');
        $initial = $this->state();
        self::assertCount(2, $initial['attendance_records']);
        self::assertCount(2, $initial['attendance_corrections']);
        $this->assertDatabaseHas('meetings', ['id' => $this->id, 'version' => 1, 'recorded' => true]);
        $this->assertDatabaseHas('attendance_records', $assertKey + ['status' => 'absent', 'note' => 'Catatan awal', 'recorded_by' => $this->guru->id]);
        $this->assertDatabaseHas('attendance_corrections', $assertKey + ['version' => 1, 'old_status' => null, 'old_note' => null,
            'new_status' => 'absent', 'new_note' => 'Catatan awal', 'actor_id' => $this->guru->id, 'reason' => null]);

        $this->travel(2)->minutes();
        $edit = $this->form(1) + $spoof;
        $edit['attendance'][$this->b] = ['status' => 'excused', 'note' => ' Catatan baru '];
        $this->putJson($this->url(), $edit)->assertUnprocessable()->assertJsonValidationErrors('reason');
        self::assertSame($initial, $this->state());
        $edit['reason'] = ' Konfirmasi ulang ';
        $this->putJson($this->url(), $edit)->assertOk()->assertJsonPath('version', 2);
        $this->assertDatabaseHas('attendance_corrections', $assertKey + ['version' => 2, 'old_status' => 'absent', 'old_note' => 'Catatan awal',
            'new_status' => 'excused', 'new_note' => 'Catatan baru', 'actor_id' => $this->guru->id, 'reason' => 'Konfirmasi ulang', 'created_at' => now()->toDateTimeString()]);
        $changed = $this->state();
        self::assertCount(2, $changed['attendance_records']);
        self::assertCount(3, $changed['attendance_corrections']);
        self::assertSame($initial['attendance_records'][0], $changed['attendance_records'][0]);
        self::assertSame($initial['attendance_corrections'], array_slice($changed['attendance_corrections'], 0, 2));
        $this->get($this->url())->assertOk()->assertViewHas('records', fn ($rows) => $rows->get($this->b)->note === 'Catatan baru')
            ->assertViewHas('history', fn ($rows) => $rows->count() === 3 && $rows->first()->at instanceof Carbon
                && $rows->first()->at->format('H:i e') === '08:17 Asia/Makassar' && $rows->first()->actor === $this->guru->name)
            ->assertSeeText('Konfirmasi ulang')->assertDontSee($foreign->email);

        $edit['version'] = '2';
        $this->putJson($this->url(), $edit)->assertOk()->assertJsonPath('version', 2);
        self::assertSame($changed, $this->state());
        $edit['attendance'][$this->b]['note'] = '';
        $this->putJson($this->url(), $edit)->assertOk()->assertJsonPath('version', 3);
        $this->assertDatabaseHas('attendance_corrections', $assertKey + ['version' => 3, 'old_status' => 'excused', 'new_status' => 'excused',
            'old_note' => 'Catatan baru', 'new_note' => null]);
        Notification::assertNothingSent();
    }

    public function test_second_editor_and_identical_retries_receive_409_without_changing_any_row(): void
    {
        $this->putJson($this->url(), $this->form())->assertOk();
        $first = $this->state();
        $this->put($this->url(), $this->form())->assertStatus(409)->assertSeeText('Muat ulang pertemuan')->assertDontSee('Catatan awal');
        self::assertSame($first, $this->state());

        $pageA = $this->get($this->url())->assertOk()->viewData('meeting');
        $pageB = $this->get($this->url())->assertOk()->viewData('meeting');
        $edit = $this->form($pageA->version) + ['reason' => 'Koreksi A'];
        $edit['attendance'][$this->a]['status'] = 'sick';
        $this->putJson($this->url(), $edit)->assertOk();
        $saved = $this->state();
        $this->putJson($this->url(), $edit)->assertStatus(409)->assertJsonValidationErrors('version');
        self::assertSame($saved, $this->state());
        $this->putJson($this->url(), $this->form($pageB->version) + ['reason' => 'Koreksi B'])->assertStatus(409);
        self::assertSame($saved, $this->state());
    }

    public function test_foreign_missing_duplicate_invalid_and_empty_rosters_do_not_write_partial_rows(): void
    {
        $outside = DB::table('students')->insertGetId(['name' => 'Siswa di luar pertemuan']);
        $row = ['status' => 'present'];
        $before = $this->state();
        foreach ([
            [[$this->a => $row, $outside => $row], 'attendance'],
            [[$this->a => $row], "attendance.$this->b.status"],
            [[['student_id' => $this->a] + $row, ['student_id' => $this->a] + $row, ['student_id' => $this->b] + $row], 'attendance'],
            [[$this->a => $row, $this->b => ['status' => '']], "attendance.$this->b.status"],
            [[$this->a => $row, $this->b => ['status' => 'sick', 'note' => ['bukan teks']]], "attendance.$this->b.note"],
        ] as [$rows, $error]) {
            $this->putJson($this->url(), ['version' => 0, 'attendance' => $rows])->assertUnprocessable()->assertJsonValidationErrors($error);
            self::assertSame($before, $this->state());
        }
        $empty = $this->meeting(ids: []);
        $before = $this->state($empty);
        $this->get($this->url($empty))->assertOk()->assertSeeText('Daftar siswa belum tersedia')->assertDontSee('data-attendance-form', false);
        $this->putJson($this->url($empty), $this->form())->assertUnprocessable()->assertJsonValidationErrors('attendance');
        self::assertSame($before, $this->state($empty));
    }

    public function test_urlencoded_duplicate_is_rejected_even_when_php_returns_a_complete_parsed_form(): void
    {
        $body = http_build_query($this->form()).'&attendance['.$this->b.'][status]=present';
        parse_str($body, $parsed);
        self::assertSame('present', $parsed['attendance'][$this->b]['status']);
        $before = $this->state();
        $headers = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8', 'HTTP_ACCEPT' => 'application/json'];
        $this->call('PUT', $this->url(), $parsed, [], [], $headers, $body)->assertUnprocessable()->assertJsonValidationErrors('attendance');
        self::assertSame($before, $this->state());
        // Form Blade normal memakai POST dengan _method=PUT.
        $valid = ['_method' => 'PUT'] + $this->form();
        $this->call('POST', $this->url(), $valid, [], [], $headers, http_build_query($valid))->assertOk()->assertJsonPath('version', 1);
    }

    public function test_raw_json_rejects_repeated_members_before_version_or_student_rows_can_be_overwritten(): void
    {
        $before = $this->state();
        $headers = ['CONTENT_TYPE' => 'application/json; charset=utf-8', 'HTTP_ACCEPT' => 'application/json'];
        $rows = json_encode($this->form()['attendance'], JSON_THROW_ON_ERROR);
        foreach ([
            '{"version":0,"\u0076ersion":1,"attendance":'.$rows.'}',
            '{"version":0,"attendance":{},"attendance":'.$rows.'}',
            '{"version":0,"attendance":{"'.$this->a.'":{"note":"privat"},'.substr($rows, 1).'}',
            '{"version":0,"attendance":{"'.$this->a.'":{"status":"absent","st\u0061tus":"present"},"'.$this->b.'":{"status":"sick"}}}',
            '{"version":0,"attendance":[{"student_id":999,"student_id":'.$this->a.',"status":"present"},'
                .'{"student_id":'.$this->b.',"status":"absent"}]}',
            '{"version":0,"attendance":'.$rows.',"reason":"privat","reason":"privat"}',
            '{"version":0,"attendance":'.$rows.',"extra":[{"\uD83C\uDF31":[],"🌱":{}}]}',
        ] as $body) {
            // Kirim byte asli: putJson() tidak dapat mewakili dua nama yang sama.
            self::assertIsArray(json_decode($body, true, flags: JSON_THROW_ON_ERROR));
            $this->call('PUT', $this->url(), [], [], [], $headers, $body)->assertUnprocessable()
                ->assertJsonValidationErrors('attendance')->assertDontSee('privat');
            self::assertSame($before, $this->state());
        }
        $this->call('PUT', $this->url(), [], [], [], $headers, '{"version":0,"attendance":'.$rows.',}')
            ->assertUnprocessable()->assertJsonValidationErrors('attendance');
        // PHP sudah menggabungkan field multipart; bentuk ini bukan kontrak form Blade.
        $this->call('POST', $this->url(), ['_method' => 'PUT'] + $this->form(), [], [],
            ['CONTENT_TYPE' => 'multipart/form-data; boundary=example', 'HTTP_ACCEPT' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attendance');
        self::assertSame($before, $this->state());
    }

    public function test_json_list_preserves_punctuation_escapes_and_same_field_names_in_different_objects(): void
    {
        $note = 'Fiktif: "status": [ { } ], garis \\ dan kutip \\"; 🌱';
        $this->putJson($this->url(), ['version' => 0, 'attendance' => [
            ['student_id' => $this->a, 'status' => 'present', 'note' => $note],
            ['student_id' => $this->b, 'status' => 'sick', 'note' => $note],
        ]])->assertOk()->assertJsonPath('version', 1);
        foreach ([$this->a, $this->b] as $student) {
            $this->assertDatabaseHas('attendance_records', ['meeting_id' => $this->id, 'student_id' => $student, 'note' => $note]);
        }
    }

    public function test_html_validation_returns_to_own_meeting_with_renderable_old_input_only(): void
    {
        $input = $this->form() + ['password' => 'privat', 'reason' => 'bukan koreksi', '_token' => 'privat'];
        $input['attendance'][$this->a]['note'] = '<catatan uji>';
        $input['attendance'][$this->b]['note'] = ['privat'];
        $input['attendance'][0] = ['status' => 'absent', 'note' => 'privat'];
        $field = "attendance.$this->b.note";
        $before = $this->state();
        $this->from(route('teacher.classes'))->put($this->url(), $input)->assertRedirectToRoute('teacher.attendance', $this->id)
            ->assertSessionHasErrors($field)->assertSessionMissing('success');
        $old = session()->getOldInput();
        self::assertSame(['attendance'], array_keys($old));
        self::assertSame([$this->a, $this->b], array_keys($old['attendance']));
        self::assertSame('', $old['attendance'][$this->b]['note']);
        $this->withCookie(config('session.cookie'), session()->getId())->get($this->url())->assertOk()
            ->assertSee('&lt;catatan uji&gt;', false)->assertSee('id="galat-'.$field.'"', false)->assertDontSee('value="privat"', false);
        self::assertSame($before, $this->state());
    }

    public function test_before_wita_start_is_rejected_but_the_exact_start_is_allowed(): void
    {
        $this->travelTo(Carbon::parse('2027-01-04 23:59:59', 'UTC')); // 07:59:59 WITA.
        foreach ([$this->id, $this->meeting('2027-01-06')] as $id) {
            $before = $this->state($id);
            $response = $this->putJson($this->url($id), $this->form())->assertUnprocessable()->assertJsonValidationErrors('attendance');
            self::assertStringContainsString('WITA', $response->json('message'));
            self::assertSame($before, $this->state($id));
        }
        $this->travel(1)->second();
        $this->putJson($this->url(), $this->form())->assertOk()->assertJsonPath('version', 1);
    }

    public function test_failure_writing_audit_rolls_back_status_note_version_and_every_audit_row(): void
    {
        $this->putJson($this->url(), $this->form())->assertOk();
        $before = $this->state();
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_starts_with($sql, 'insert into `attendance_corrections`')) {
                throw new QueryException('mysql', $sql, [], new \RuntimeException('Simulasi gagal menulis audit'));
            }
        });
        $edit = $this->form(1) + ['reason' => 'Pembetulan'];
        $edit['attendance'][$this->a]['status'] = 'sick';
        $edit['attendance'][$this->b]['note'] = 'Belum tersimpan';
        $this->putJson($this->url(), $edit)->assertServiceUnavailable()->assertDontSee('Belum tersimpan')->assertDontSee('insert into');
        self::assertSame($before, $this->state());
    }
}