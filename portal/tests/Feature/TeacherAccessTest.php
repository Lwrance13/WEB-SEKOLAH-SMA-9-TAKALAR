<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Attendance\TeacherScope;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class TeacherAccessTest extends TestCase
{
    use DatabaseTransactions;

    private const TODAY = '2026-12-02';
    private const YESTERDAY = '2026-12-01';
    private const TOMORROW = '2026-12-03';
    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        // Masih tanggal 1 di UTC; di Makassar sudah tanggal 2, pukul 00:15.
        $this->travelTo(Carbon::parse('2026-12-01 16:15:00', 'UTC'));
        $this->password = bin2hex(random_bytes(16));
    }

    private function account(string $name, bool $attendance = true, bool $operator = false): User
    {
        $user = new User(['name' => $name, 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => $this->password]);
        $user->is_operator = $operator;
        $user->save();
        if ($attendance) {
            DB::table('user_permissions')->insert(['user_id' => $user->id, 'permission' => 'manage-attendance']);
        }

        return $user;
    }

    private function assign(User $user, int $class, string $start = self::TODAY, ?string $end = null): void
    {
        DB::table('teaching_assignments')->insert(['user_id' => $user->id, 'class_id' => $class, 'start_date' => $start, 'end_date' => $end]);
    }

    private function student(string $name, int $class, string $start = self::TODAY, ?string $end = null): int
    {
        $id = DB::table('students')->insertGetId(['name' => $name]);
        DB::table('class_memberships')->insert(['student_id' => $id, 'class_id' => $class, 'start_date' => $start, 'end_date' => $end]);

        return $id;
    }

    private function meeting(User $user, int $class, string $subject, string $date = self::TODAY, string $start = '08:00'): int
    {
        $slot = ['teacher_id' => $user->id, 'class_id' => $class, 'subject_id' => DB::table('subjects')->insertGetId(['name' => $subject]),
            'date' => $date, 'start_time' => $start, 'end_time' => '09:00', 'period' => '1–2'];
        $schedule = DB::table('schedules')->insertGetId($slot + ['kind' => 'once', 'start_date' => $date, 'end_date' => $date]);

        return DB::table('meetings')->insertGetId($slot + ['schedule_id' => $schedule, 'version' => 2, 'recorded' => true]);
    }

    private function assertMeetingHidden(TeacherScope $scope, User $user, int $id): void
    {
        try {
            $scope->meeting($user, $id);
            self::fail('Pertemuan di luar penugasan tidak boleh dikembalikan.');
        } catch (HttpExceptionInterface $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }

    public function test_guest_and_teacher_sessions_are_isolated_from_publication_management(): void
    {
        foreach (['teacher.dashboard', 'teacher.classes'] as $name) {
            $this->get(route($name))->assertRedirectToRoute('teacher.login');
            $this->getJson(route($name))->assertUnauthorized();
        }
        $user = $this->account('Guru tanpa penugasan');
        $this->get(route('teacher.login'))->assertOk()->assertViewIs('teacher.login');
        $old = session()->getId();
        $token = session()->token();
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $old)->post(route('teacher.login.store'), ['email' => strtoupper($user->email), 'password' => $this->password])
            ->assertRedirectToRoute('teacher.dashboard')->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user, 'web');
        $signedIn = session()->getId();
        self::assertNotSame($old, $signedIn);
        self::assertNotSame($token, $signedInToken = session()->token());
        self::assertEmpty(session()->getHandler()->read($old));

        Auth::forgetGuards();
        $this->withCookie($cookie, $signedIn)->get(route('teacher.dashboard'))->assertOk()->assertViewIs('teacher.dashboard')
            ->assertViewHas('date', self::TODAY)->assertViewHas('guru', fn (User $guru) => $guru->is($user))->assertSeeText('Tidak ada pertemuan');
        $this->get(route('teacher.classes'))->assertOk()->assertViewIs('teacher.classes')->assertSeeText('Belum ada kelas ditugaskan');
        $this->get(route('admin.publikasi.index'))->assertForbidden();
        $this->get(route('teacher.logout'))->assertStatus(405);
        $this->post(route('teacher.logout'))->assertRedirectToRoute('teacher.login');
        $this->assertGuest('web');
        self::assertNotSame($signedIn, session()->getId());
        self::assertNotSame($signedInToken, session()->token());
        self::assertEmpty(session()->getHandler()->read($signedIn));
        Auth::forgetGuards();
        $this->withCookie($cookie, $signedIn)->get(route('teacher.classes'))->assertRedirectToRoute('teacher.login');
    }

    public function test_login_does_not_disclose_whether_an_account_exists_or_has_permission(): void
    {
        $publisher = $this->account('Operator publikasi', false, true);
        $denied = $this->account('Pengguna biasa', false);
        $teacher = $this->account('Guru');
        $class = DB::table('classes')->insertGetId(['name' => 'Kelas privat']);
        $this->student('Siswa privat', $class);
        foreach ([$publisher, $denied] as $user) {
            $this->assign($user, $class); // Penugasan saja bukan izin portal.
        }
        $message = 'Email atau kata sandi tidak sesuai.';
        foreach ([[$denied->email, $this->password], [$publisher->email, $this->password], ['tidak-ada@example.test', $this->password],
            [$teacher->email, 'sandi-yang-salah']] as [$email, $password]) {
            $this->post(route('teacher.login.store'), ['email' => $email, 'password' => $password, 'token_privat' => 'jangan disimpan'])
                ->assertRedirectToRoute('teacher.login')->assertSessionHasErrors(['email' => $message])->assertSessionHas('_old_input', ['email' => $email]);
            $this->assertGuest('web');
        }
        $this->postJson(route('teacher.login.store'), ['email' => ['bukan string'], 'password' => $this->password])->assertUnprocessable()
            ->assertJsonPath('message', $message)->assertDontSee($this->password);
        foreach ([$publisher, $denied] as $user) {
            $this->actingAs($user, 'web');
            foreach (['teacher.dashboard', 'teacher.classes'] as $name) {
                $this->get(route($name))->assertForbidden()->assertDontSeeText('Siswa privat');
            }
            self::assertTrue(app(TeacherScope::class)->classes($user)->isEmpty());
        }
    }

    public function test_login_limit_counts_six_attempts_per_ip_not_per_email(): void
    {
        $url = route('teacher.login.store');
        $teacher = $this->account('Guru uji batas');
        for ($i = 1; $i <= 6; $i++) {
            $this->postJson($url, ['email' => "guru-$i@example.test", 'password' => $this->password])->assertUnprocessable();
        }
        $credentials = ['email' => $teacher->email, 'password' => $this->password];
        $this->postJson($url, $credentials)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGuest('web');
        $this->travel(61)->seconds();
        $this->post($url, $credentials)->assertRedirectToRoute('teacher.dashboard');
    }

    public function test_classes_students_and_meetings_are_scoped_for_two_teachers_and_an_attendance_operator(): void
    {
        $a = $this->account('Guru A');
        $b = $this->account('Guru B');
        $operator = $this->account('Operator absensi', true, true);
        $x = DB::table('classes')->insertGetId(['name' => 'Kelas Anggrek']);
        $y = DB::table('classes')->insertGetId(['name' => 'Kelas Melati']);
        $this->assign($a, $x, self::TODAY, self::TODAY);
        $this->assign($b, $y, self::YESTERDAY);
        $this->assign($operator, $y);
        $studentX = $this->student('Siswa Anggrek', $x, self::TODAY, self::TODAY);
        $this->student('Siswa Melati', $y);
        $this->student('Siswa belum masuk', $x, self::TOMORROW);
        $this->student('Siswa sudah keluar', $x, self::YESTERDAY, self::YESTERDAY);
        $ma = $this->meeting($a, $x, 'Biologi');
        $mb = $this->meeting($b, $y, 'Fisika');
        $mo = $this->meeting($operator, $y, 'Sejarah', self::TODAY, '07:00');
        $scope = app(TeacherScope::class);

        $this->actingAs($a, 'web')->get(route('teacher.classes', ['class_id' => $x]))->assertOk()->assertSeeText('Siswa Anggrek')
            ->assertDontSeeText('Siswa Melati')->assertDontSeeText('Siswa sudah keluar')->assertDontSeeText('Siswa belum masuk')
            ->assertViewHas('students', fn ($rows) => $rows->count() === 1 && (array) $rows->first() === [
                'id' => $studentX, 'name' => 'Siswa Anggrek', 'class_id' => $x, 'class_name' => 'Kelas Anggrek',
            ]);
        foreach ([[$a, $ma, $x, $y], [$b, $mb, $y, $x], [$operator, $mo, $y, $x]] as [$actor, $own, $assigned, $other]) {
            $this->actingAs($actor, 'web');
            foreach ([[], ['date' => self::TODAY, 'class_id' => $assigned]] as $filter) {
                $this->get(route('teacher.dashboard', $filter))->assertOk()->assertViewHas('meetings', fn ($rows) => $rows->pluck('id')->all() === [$own])
                    ->assertViewHas('classes', fn ($rows) => $rows->pluck('id')->all() === [$assigned]);
            }
            $this->get(route('teacher.classes'))->assertOk()->assertSeeText($assigned === $x ? 'Siswa Anggrek' : 'Siswa Melati')
                ->assertDontSeeText($assigned === $x ? 'Siswa Melati' : 'Siswa Anggrek');
            foreach (['teacher.dashboard', 'teacher.classes'] as $route) {
                $this->get(route($route, ['class_id' => $other]))->assertNotFound()->assertDontSeeText('Siswa Anggrek')->assertDontSeeText('Siswa Melati');
            }
            foreach (array_diff([$ma, $mb, $mo], [$own]) as $foreign) {
                $this->assertMeetingHidden($scope, $actor, $foreign);
            }
        }
        $view = $scope->meeting($a, $ma);
        self::assertSame([$ma, 'Kelas Anggrek', 'Biologi', '08:00', '09:00', '1–2', 2, true],
            [$view->id, $view->class_name, $view->subject, $view->start, $view->end, $view->period, $view->version, $view->recorded]);
        self::assertInstanceOf(Carbon::class, $view->date);
        self::assertSame('2026-12-02 00:00 Asia/Makassar', $view->date->format('Y-m-d H:i e'));
    }

    public function test_history_requires_an_assignment_on_both_dates_and_revocation_closes_access(): void
    {
        $a = $this->account('Guru historis');
        $x = DB::table('classes')->insertGetId(['name' => 'Kelas historis']);
        $this->assign($a, $x, self::YESTERDAY, self::YESTERDAY);
        $old = $this->meeting($a, $x, 'Mapel historis', self::YESTERDAY);
        $gapDate = '2026-11-30';
        $gap = $this->meeting($a, $x, 'Mapel di luar penugasan', $gapDate);
        $scope = app(TeacherScope::class);
        $this->actingAs($a, 'web');
        $this->assertMeetingHidden($scope, $a, $old);
        $this->get(route('teacher.dashboard', ['class_id' => $x, 'date' => self::YESTERDAY]))->assertNotFound()->assertDontSeeText('Mapel historis');
        $this->get(route('teacher.classes'))->assertOk()->assertSeeText('Belum ada kelas ditugaskan');

        $this->assign($a, $x, self::TODAY, self::TODAY); // Baris baru; kedua batas inklusif.
        $this->get(route('teacher.dashboard', ['class_id' => $x, 'date' => self::YESTERDAY]))->assertOk()->assertSeeText('Mapel historis');
        self::assertSame($old, $scope->meeting($a, $old)->id);
        $this->assertMeetingHidden($scope, $a, $gap);
        $this->get(route('teacher.dashboard', ['date' => $gapDate]))->assertOk()->assertDontSeeText('Mapel di luar penugasan');
        $this->get(route('teacher.dashboard', ['class_id' => $x, 'date' => $gapDate]))->assertNotFound()->assertDontSeeText('Mapel di luar penugasan');

        DB::table('user_permissions')->where(['user_id' => $a->id, 'permission' => 'manage-attendance'])->delete();
        $this->assertMeetingHidden($scope, $a, $old);
        $this->get(route('teacher.dashboard'))->assertForbidden()->assertDontSeeText('Mapel historis');
    }

    public function test_malformed_filters_are_rejected_without_falling_back_to_an_unfiltered_list(): void
    {
        $a = $this->account('Guru filter');
        $x = DB::table('classes')->insertGetId(['name' => 'Kelas filter']);
        $this->assign($a, $x);
        $this->student('Siswa filter privat', $x);
        $this->meeting($a, $x, 'Mapel filter privat');
        $this->actingAs($a, 'web');
        foreach ([['date' => '2026-02-29'], ['date' => '2026-2-2'], ['date' => ['2026-12-02']], ['date' => ''],
            ['class_id' => '0'], ['class_id' => [$x]], ['class_id' => '1e2'], ['teacher_id' => $a->id]] as $filter) {
            $this->get(route('teacher.dashboard', $filter))->assertUnprocessable()->assertDontSeeText('Mapel filter privat');
        }
        $this->get(route('teacher.classes', ['student_id' => '1']))->assertUnprocessable()->assertDontSeeText('Siswa filter privat');
    }
}