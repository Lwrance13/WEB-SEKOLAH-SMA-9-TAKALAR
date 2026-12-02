<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class AttendanceNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private const DAY = '2027-01-05';
    private const NOTE = 'Catatan sintetis khusus penguji';
    private User $guru;
    private int $classId;
    private int $subject;
    private int $student;
    private int $meeting;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        $this->travelTo(Carbon::parse(self::DAY.' 10:00', 'Asia/Makassar'));
        $this->guru = $this->teacher('A');
        $this->classId = $this->assignedClass($this->guru, 'A');
        $this->subject = DB::table('subjects')->insertGetId(['name' => 'Mapel sintetis']);
        $this->student = $this->student('Siswa fiktif Anggrek');
        $this->meeting = $this->meeting($this->guru, $this->classId, [$this->student]);
    }

    private function teacher(string $label): User
    {
        $teacher = User::create(['name' => 'Guru uji '.$label, 'email' => bin2hex(random_bytes(8)).'@example.test',
            'password' => bin2hex(random_bytes(24))]);
        DB::table('user_permissions')->insert(['user_id' => $teacher->id, 'permission' => 'manage-attendance']);

        return $teacher;
    }

    private function assignedClass(User $teacher, string $label): int
    {
        $id = DB::table('classes')->insertGetId(['name' => 'Kelas uji '.$label]);
        DB::table('teaching_assignments')->insert(['user_id' => $teacher->id, 'class_id' => $id, 'start_date' => self::DAY]);

        return $id;
    }

    private function student(string $name): int
    {
        return DB::table('students')->insertGetId(['name' => $name]);
    }

    private function meeting(User $teacher, int $class, array $roster): int
    {
        $slot = ['teacher_id' => $teacher->id, 'class_id' => $class, 'subject_id' => $this->subject, 'date' => self::DAY,
            'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1–2'];
        $schedule = DB::table('schedules')->insertGetId($slot + ['kind' => 'once', 'start_date' => self::DAY, 'end_date' => self::DAY]);
        $meeting = DB::table('meetings')->insertGetId($slot + ['schedule_id' => $schedule]);
        DB::table('meeting_rosters')->insert(array_map(static fn (int $id): array => ['meeting_id' => $meeting, 'student_id' => $id], $roster));

        return $meeting;
    }

    private function save(User $teacher, int $meeting, array $statuses, int $version = 0): void
    {
        $this->actingAs($teacher, 'web')->putJson(route('teacher.attendance.save', $meeting), [
            'version' => $version, 'attendance' => array_map(static fn (string $s): array => ['status' => $s, 'note' => self::NOTE], $statuses),
            'reason' => 'Pembetulan fiktif',
        ])->assertOk()->assertJsonPath('version', $version + 1);
        $this->assertNoDelivery();
    }

    private function payload(): array
    {
        return ['meeting_id' => $this->meeting, 'student_id' => $this->student, 'version' => 1, 'confirmed' => '1'];
    }

    private function assertNoDelivery(): void
    {
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_guest_and_user_without_permission_cannot_read_or_submit(): void
    {
        $index = route('teacher.notifications');
        $send = route('teacher.notifications.send');
        $this->get($index)->assertRedirectToRoute('teacher.login');
        $this->getJson($index)->assertUnauthorized();
        $this->postJson($send, $this->payload())->assertUnauthorized();

        $this->save($this->guru, $this->meeting, [$this->student => 'absent']);
        DB::table('user_permissions')->where('user_id', $this->guru->id)->delete();
        $this->get($index)->assertForbidden()->assertDontSeeText('Siswa fiktif Anggrek');
        $this->postJson($send, $this->payload())->assertForbidden()->assertDontSee('Siswa fiktif Anggrek');
        $this->assertNoDelivery();
    }

    public function test_only_recorded_non_present_roster_entries_appear_without_reasons_recipients_or_send_controls(): void
    {
        $sick = $this->student('Siswa fiktif Merah');
        $excused = $this->student('Siswa fiktif <Biru>');
        $present = $this->student('Siswa fiktif Hijau');
        $statuses = [$this->student => 'absent', $sick => 'sick', $excused => 'excused', $present => 'present'];
        $id = $this->meeting($this->guru, $this->classId, array_keys($statuses));
        $this->save($this->guru, $id, $statuses);

        $notRecorded = $this->student('Siswa pertemuan belum dicatat');
        $unfinished = $this->meeting($this->guru, $this->classId, [$notRecorded]);
        // Bahkan baris status parsial tidak sah untuk tinjauan bila pertemuan belum tercatat.
        DB::table('attendance_records')->insert(['meeting_id' => $unfinished, 'student_id' => $notRecorded,
            'status' => 'absent', 'recorded_by' => $this->guru->id]);

        $page = $this->get(route('teacher.notifications'))->assertOk()->assertViewIs('teacher.notifications-disabled')
            ->assertSeeText('Tidak ada pesan yang dikirim')
            ->assertSeeText('Siswa fiktif Anggrek')->assertSeeText('Siswa fiktif Merah')->assertSee('Siswa fiktif &lt;Biru&gt;', false)
            ->assertSeeText('Kelas uji A')->assertSeeText('Mapel sintetis')->assertSeeText('08:00 WITA')
            ->assertDontSeeText('Siswa fiktif Hijau')->assertDontSeeText('Siswa pertemuan belum dicatat')
            ->assertDontSee(self::NOTE)->assertDontSee('Pembetulan fiktif')->assertDontSee('Penerima: wali terverifikasi')
            ->assertDontSee('Kirim notifikasi')->assertDontSee('Coba kirim')->assertDontSee('name="student_id"', false);
        self::assertTrue($page->headers->hasCacheControlDirective('no-store'));
        $dom = new \DOMDocument;
        $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        self::assertSame(3, $xpath->query('//blockquote')->length);
        self::assertSame(0, $xpath->query('//*[@id="konten"]//form')->length);
        $this->assertNoDelivery();
    }

    public function test_foreign_meetings_wrong_student_and_revoked_or_mistimed_assignments_remain_private(): void
    {
        $b = $this->teacher('B');
        $classB = $this->assignedClass($b, 'B');
        $studentB = $this->student('Siswa fiktif Melati');
        $meetingB = $this->meeting($b, $classB, [$studentB]);
        $this->save($b, $meetingB, [$studentB => 'absent']);
        $index = route('teacher.notifications');
        $send = route('teacher.notifications.send');
        $this->get($index)->assertOk()->assertSeeText('Siswa fiktif Melati')->assertDontSeeText('Siswa fiktif Anggrek');
        $this->save($this->guru, $this->meeting, [$this->student => 'absent']);
        // Mengampu kelas yang sama tetap tidak membuka pertemuan milik guru lain.
        DB::table('teaching_assignments')->insert(['user_id' => $this->guru->id, 'class_id' => $classB, 'start_date' => self::DAY]);
        $this->get($index)->assertOk()->assertSeeText('Siswa fiktif Anggrek')->assertDontSeeText('Siswa fiktif Melati');
        $foreign = $this->postJson($send, array_replace($this->payload(), ['meeting_id' => $meetingB, 'student_id' => $studentB]))
            ->assertNotFound()->assertDontSee('Siswa fiktif Melati')->json();
        foreach ([['student_id' => $studentB], ['meeting_id' => PHP_INT_MAX], ['student_id' => PHP_INT_MAX]] as $change) {
            $this->postJson($send, array_replace($this->payload(), $change))->assertNotFound()->assertExactJson($foreign);
        }

        $this->travel(1)->days();
        $assignment = DB::table('teaching_assignments')->where(['user_id' => $this->guru->id, 'class_id' => $this->classId]);
        foreach ([['end_date' => self::DAY], ['start_date' => '2027-01-06', 'end_date' => null]] as $dates) {
            $assignment->update($dates);
            $this->get($index)->assertOk()->assertSeeText('Tidak ada pesan untuk ditinjau')->assertDontSeeText('Siswa fiktif Anggrek');
            $this->postJson($send, $this->payload())->assertNotFound()->assertExactJson($foreign);
        }
        $this->assertNoDelivery();
    }

    public function test_confirmation_and_client_claims_never_authorize_delivery_or_flash_input(): void
    {
        $this->save($this->guru, $this->meeting, [$this->student => 'absent']);
        $send = route('teacher.notifications.send');
        $body = $this->payload();
        unset($body['confirmed']);
        $claims = ['guardian_verified' => true, 'consent' => true, 'school_approved' => true,
            'recipient' => 'PENERIMA-SINTETIS', 'message' => self::NOTE];
        $this->post($send.'?confirmed=1', $body + $claims)->assertUnprocessable()->assertSeeText('Konfirmasi')
            ->assertSessionMissing('_old_input')->assertDontSee(self::NOTE)->assertDontSee('PENERIMA-SINTETIS');
        foreach ([['confirmed' => true], ['version' => '1e0'], ['meeting_id' => [$this->meeting]], ['student_id' => 0]] as $invalid) {
            $this->postJson($send, array_replace($this->payload(), $invalid))->assertUnprocessable();
        }

        foreach ([$this->payload(), $this->payload() + $claims] as $attempt) {
            $this->post($send, $attempt)->assertStatus(501)->assertSeeText('Pengiriman belum diaktifkan')
                ->assertSeeText('Verifikasi wali dan persetujuan')->assertDontSee('PENERIMA-SINTETIS')->assertDontSee(self::NOTE)
                ->assertSessionMissing('_old_input')->assertSessionMissing('success');
        }
        $json = $this->postJson($send, $this->payload() + $claims)->assertStatus(501)->assertDontSee('PENERIMA-SINTETIS')
            ->assertDontSee(self::NOTE)->assertSessionMissing('success');
        self::assertSame(['message'], array_keys($json->json()));
        self::assertStringContainsString('Tidak ada pesan yang dikirim.', $json->json('message'));
        self::assertTrue($json->headers->hasCacheControlDirective('no-store'));
        $this->assertDatabaseHas('meetings', ['id' => $this->meeting, 'version' => 1]);
        self::assertSame(1, DB::table('attendance_corrections')->where('meeting_id', $this->meeting)->count());
        $this->assertNoDelivery();
    }

    public function test_correction_invalidates_old_version_even_if_still_absent_and_present_removes_candidate(): void
    {
        $index = route('teacher.notifications');
        $send = route('teacher.notifications.send');
        $this->save($this->guru, $this->meeting, [$this->student => 'absent']);
        $this->get($index)->assertOk()->assertSeeText('Siswa fiktif Anggrek');
        $this->save($this->guru, $this->meeting, [$this->student => 'excused'], 1);
        $this->postJson($send, $this->payload())->assertConflict()->assertDontSee(self::NOTE);
        $this->postJson($send, array_replace($this->payload(), ['version' => 2]))->assertStatus(501);
        $this->save($this->guru, $this->meeting, [$this->student => 'present'], 2);
        $this->get($index)->assertOk()->assertSeeText('Tidak ada pesan untuk ditinjau')->assertDontSeeText('Siswa fiktif Anggrek');
        foreach ([1, 2] as $stale) {
            $this->postJson($send, array_replace($this->payload(), ['version' => $stale]))->assertConflict();
        }
        $this->postJson($send, array_replace($this->payload(), ['version' => 3, 'status' => 'absent']))->assertNotFound();
        $this->assertNoDelivery();
    }
}