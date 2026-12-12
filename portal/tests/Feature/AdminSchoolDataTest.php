<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class AdminSchoolDataTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;
    private User $teacher;
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = strtoupper(bin2hex(random_bytes(4)));
        $this->operator = new User(['name' => 'Operator data kelas', 'email' => "op-{$this->key}@example.test", 'password' => 'sandi-operator-uji']);
        $this->operator->saveOrFail();
        DB::table('user_permissions')->insert(['user_id' => $this->operator->id, 'permission' => 'manage-school-data']);
        $this->teacher = User::create(['name' => "Guru {$this->key}", 'email' => "guru-{$this->key}@example.test", 'password' => 'sandi-guru-uji-12']);
        DB::table('user_permissions')->insert(['user_id' => $this->teacher->id, 'permission' => 'manage-attendance']);
    }

    private function xlsx(array $sheets): UploadedFile
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as $title => $rows) {
            $sheet = $book->createSheet()->setTitle($title);
            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    is_string($value)
                        ? $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING)
                        : $sheet->setCellValue([$c + 1, $r + 1], $value);
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'data.xlsx', null, null, true);
    }

    private function import(UploadedFile $file, string $date)
    {
        return $this->actingAs($this->operator, 'web')
            ->post(route('admin.kelas.import.store'), ['file' => $file, 'start_date' => $date]);
    }

    private function classId(string $name): ?int
    {
        return DB::table('classes')->where('name', $name)->value('id');
    }

    public function test_only_operators_manage_class_data(): void
    {
        $this->get(route('admin.kelas.index'))->assertRedirect();
        $this->actingAs($this->teacher, 'web');
        $this->get(route('admin.kelas.index'))->assertForbidden();
        $this->post(route('admin.kelas.store'), ['name' => "Kelas {$this->key}"])->assertForbidden();
        $this->post(route('admin.kelas.import.store'), [])->assertForbidden();
        self::assertNull($this->classId("Kelas {$this->key}"));
    }

    public function test_operator_builds_a_class_and_the_teacher_sees_it_until_the_assignment_ends(): void
    {
        $name = "X Uji {$this->key}";
        $today = now('Asia/Makassar')->toDateString();
        $this->actingAs($this->operator, 'web');
        $this->get(route('admin.kelas.index'))->assertOk()->assertSeeText('Data kelas');

        $this->post(route('admin.kelas.store'), ['name' => $name])->assertRedirect();
        $id = $this->classId($name);
        self::assertNotNull($id);
        $this->post(route('admin.kelas.store'), ['name' => mb_strtolower($name)])->assertSessionHasErrors('name');
        self::assertSame(1, DB::table('classes')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->count());

        $this->post(route('admin.kelas.students.store', $id), ['name' => 'Siswa Contoh Demo', 'nis' => '00123', 'start_date' => $today])->assertSessionHas('success');
        $this->post(route('admin.kelas.students.store', $id), ['name' => 'Siswa Contoh Demo', 'nis' => '00123', 'start_date' => $today])
            ->assertSessionHas('success', 'Siswa Contoh Demo sudah ada di kelas ini.');
        $this->post(route('admin.kelas.teachers.store', $id), ['user_id' => $this->operator->id, 'start_date' => $today])->assertSessionHasErrors('user_id');
        $this->post(route('admin.kelas.teachers.store', $id), ['user_id' => $this->teacher->id, 'start_date' => $today])->assertSessionHas('success');
        $this->get(route('admin.kelas.show', $id))->assertOk()->assertSeeText('Siswa Contoh Demo')->assertSeeText('NIS 00123')->assertSeeText($this->teacher->name);

        $this->actingAs($this->teacher, 'web')->get(route('teacher.classes'))->assertOk()->assertSeeText($name);

        $assignment = DB::table('teaching_assignments')->where('user_id', $this->teacher->id)->where('class_id', $id)->value('id');
        $this->actingAs($this->operator, 'web')->delete(route('admin.kelas.teachers.destroy', [$id, $assignment]))->assertSessionHas('success');
        $this->assertDatabaseMissing('teaching_assignments', ['id' => $assignment]);
        $this->actingAs($this->teacher, 'web')->get(route('teacher.classes'))->assertOk()->assertDontSeeText($name);
    }

    public function test_excel_import_creates_everything_once_and_is_safe_to_repeat(): void
    {
        $a = "XI A {$this->key}";
        $b = "XI B {$this->key}";
        $file = fn () => $this->xlsx([
            'Siswa' => [['Nama siswa', 'Kelas', 'NIS'], ['Andi Demo', $a, "N{$this->key}1"], ['Budi Demo', $a, ''], ['Citra Demo', $b, 9876543210]],
            'Guru' => [['Email guru', 'Kelas'], [$this->teacher->email, $a], [strtoupper($this->teacher->email), $b]],
            'Mapel' => [['Mata pelajaran'], ["Mapel Demo {$this->key}"]],
            'Petunjuk' => [['Isi di bawah judul.']],
        ]);

        $this->import($file(), '2027-07-12')->assertRedirectToRoute('admin.kelas.import')->assertSessionHas('import_result', fn ($r) => $r['counts']['class_new'] === 2
            && $r['counts']['student_new'] === 3 && $r['counts']['teacher_new'] === 2 && $r['counts']['subject_new'] === 1
            && $r['skipped'] === ['Lembar Petunjuk dilewati karena judul kolomnya tidak dikenali.']);
        $this->assertDatabaseHas('students', ['name' => 'Citra Demo', 'setup_key' => 'NIS-9876543210']);
        $this->assertDatabaseHas('class_memberships', ['class_id' => $this->classId($a), 'start_date' => '2027-07-12', 'end_date' => null]);
        $this->assertDatabaseHas('teaching_assignments', ['user_id' => $this->teacher->id, 'class_id' => $this->classId($b), 'start_date' => '2027-07-12']);
        $this->assertDatabaseHas('subjects', ['name' => "Mapel Demo {$this->key}", 'is_active' => true]);

        $counts = fn () => array_map(fn ($t) => DB::table($t)->count(), ['classes', 'students', 'class_memberships', 'teaching_assignments', 'subjects']);
        $before = $counts();
        $this->import($file(), '2027-07-12')->assertSessionHas('import_result', fn ($r) => $r['counts']['student_same'] === 3
            && $r['counts']['teacher_same'] === 2 && $r['counts']['subject_same'] === 1 && $r['counts']['class_new'] === 0);
        self::assertSame($before, $counts());

        // Siswa ber-NIS yang muncul di kelas lain dipindahkan, riwayat kelas lama ditutup.
        $csv = UploadedFile::fake()->createWithContent('pindah.csv', "Nama siswa;Kelas;NIS\nAndi Demo;{$b};N{$this->key}1\n");
        $this->import($csv, '2028-01-08')->assertSessionHas('import_result', fn ($r) => $r['counts']['student_moved'] === 1);
        $andi = DB::table('students')->where('setup_key', "NIS-N{$this->key}1")->value('id');
        $this->assertDatabaseHas('class_memberships', ['student_id' => $andi, 'class_id' => $this->classId($a), 'end_date' => '2028-01-07']);
        $this->assertDatabaseHas('class_memberships', ['student_id' => $andi, 'class_id' => $this->classId($b), 'start_date' => '2028-01-08']);
    }

    public function test_a_file_with_any_bad_row_saves_nothing_and_names_each_row(): void
    {
        $before = DB::table('students')->count();
        $this->import($this->xlsx([
            'Siswa' => [['Nama siswa', 'Kelas'], ['Dewi Demo', "XII {$this->key}"], ['', "XII {$this->key}"], ['Dewi Demo', "XII {$this->key}"]],
            'Guru' => [['Email guru', 'Kelas'], ['bukan-email', "XII {$this->key}"]],
        ]), '2027-07-12')->assertRedirectToRoute('admin.kelas.import')
            ->assertSessionHasErrors(['file'])
            ->assertSessionHas('errors', fn ($bag) => collect($bag->get('file'))->contains(fn ($m) => str_starts_with($m, 'Lembar Siswa baris 3: kolom nama siswa'))
                && collect($bag->get('file'))->contains(fn ($m) => str_starts_with($m, 'Lembar Siswa baris 4: nama Dewi Demo ganda'))
                && collect($bag->get('file'))->contains('Lembar Guru baris 2: email guru tidak sah.'));

        // Kesalahan yang baru terlihat saat menyimpan juga membatalkan baris sebelumnya.
        $this->import($this->xlsx([
            'Siswa' => [['Nama siswa', 'Kelas'], ['Eka Demo', "XII {$this->key}"]],
            'Guru' => [['Email guru', 'Kelas'], ["tidak-ada-{$this->key}@example.test", "XII {$this->key}"]],
        ]), '2027-07-12')->assertSessionHasErrors(['file']);
        self::assertSame($before, DB::table('students')->count());
        self::assertNull($this->classId("XII {$this->key}"));
    }

    public function test_template_download_matches_the_import_format(): void
    {
        $response = $this->actingAs($this->operator, 'web')->get(route('admin.kelas.template'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);
        self::assertSame(['Siswa', 'Guru', 'Mapel', 'Petunjuk'], $book->getSheetNames());
        self::assertSame([['Nama siswa', 'Kelas', 'NIS']], $book->getSheetByName('Siswa')->rangeToArray('A1:C1'));
        @unlink($path);
    }

    public function test_school_data_export_requires_the_current_setup_permission(): void
    {
        $url = '/admin/kelas/impor/ekspor';
        $this->get($url)->assertRedirectToRoute('admin.login');
        $this->actingAs($this->teacher, 'web')->get($url)->assertForbidden();
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
        $this->actingAs($this->operator, 'web');
        foreach (['admin.kelas.index', 'admin.kelas.import'] as $page) {
            $this->get(route($page))->assertOk()->assertSee(route('admin.kelas.export'))->assertSeeText('Unduh data kelas (Excel)');
        }
        DB::table('user_permissions')->where('user_id', $this->operator->id)->where('permission', 'manage-school-data')->delete();
        $this->get($url)->assertForbidden();
    }

    public function test_school_data_export_is_private_active_in_wita_and_round_trips_without_changes(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-02 00:05', 'Asia/Makassar'));
        $date = '2027-02-02';
        $a = "A {$this->key}";
        $z = "Z {$this->key}";
        [$last] = $this->seedClass($z, 'Tanpa NIS');
        [$first, $student, $membership] = $this->seedClass($a, '=Nama Demo', '00123');
        DB::table('class_memberships')->where('id', $membership)->update(['end_date' => $date]);
        DB::table('class_memberships')->insert(['class_id' => $last, 'student_id' => $student, 'start_date' => '2027-02-03']);
        [, , $old] = $this->seedClass("Lama {$this->key}", 'Siswa lama');
        DB::table('class_memberships')->where('id', $old)->update(['end_date' => '2027-02-01']);
        DB::table('teaching_assignments')->insert([
            ['user_id' => $this->teacher->id, 'class_id' => $first, 'start_date' => $date, 'end_date' => $date],
            ['user_id' => $this->teacher->id, 'class_id' => $first, 'start_date' => '2027-02-05', 'end_date' => null],
            ['user_id' => $this->teacher->id, 'class_id' => $last, 'start_date' => '2026-02-01', 'end_date' => '2027-02-01'],
        ]);
        DB::table('subjects')->insert([['name' => 'Mapel aktif', 'is_active' => true], ['name' => 'Mapel lama', 'is_active' => false]]);

        $snapshot = fn () => collect(['students', 'classes', 'class_memberships', 'teaching_assignments', 'subjects'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        $response = $this->actingAs($this->operator, 'web')->get(route('admin.kelas.export'))->assertOk()
            ->assertDownload('data-kelas-2027-02-02.xlsx')->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        foreach (['private', 'no-store'] as $directive) {
            self::assertTrue($response->headers->hasCacheControlDirective($directive));
        }
        $file = UploadedFile::fake()->createWithContent('data-kelas.xlsx', $response->streamedContent());
        $book = IOFactory::load($file->getRealPath());
        try {
            $sheet = $book->getSheetByName('Siswa');
            self::assertSame([['Nama siswa', 'Kelas', 'NIS'], ['=Nama Demo', $a, '00123'], ['Tanpa NIS', $z, null]], $sheet->toArray(null, false, false));
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            self::assertSame('@', $sheet->getStyle('C2')->getNumberFormat()->getFormatCode());
            self::assertSame([['Email guru', 'Kelas'], [$this->teacher->email, $a]], $book->getSheetByName('Guru')->toArray());
            self::assertSame([['Mata pelajaran'], ['Mapel aktif']], $book->getSheetByName('Mapel')->toArray());
        } finally {
            $book->disconnectWorksheets();
        }
        $this->import($file, $date)->assertSessionHasNoErrors()->assertSessionHas('import_result', fn ($r) =>
            $r['counts']['student_same'] === 2 && $r['counts']['teacher_same'] === 1 && $r['counts']['subject_same'] === 1);
        self::assertSame($before, $snapshot());
    }

    private function seedClass(string $name, string $student, ?string $nis = null): array
    {
        $class = DB::table('classes')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        $sid = DB::table('students')->insertGetId(['name' => $student, 'setup_key' => $nis ? "NIS-{$nis}" : null, 'created_at' => now(), 'updated_at' => now()]);
        $mid = DB::table('class_memberships')->insertGetId(['student_id' => $sid, 'class_id' => $class, 'start_date' => '2026-01-01']);

        return [$class, $sid, $mid];
    }

    private function seedSchedule(int $classId, int $subjectId): int
    {
        return DB::table('schedules')->insertGetId(['teacher_id' => $this->teacher->id, 'class_id' => $classId, 'subject_id' => $subjectId,
            'kind' => 'once', 'date' => '2026-01-05', 'start_date' => '2026-01-05', 'end_date' => '2026-01-05',
            'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1']);
    }

    public function test_operator_renames_and_deletes_a_class(): void
    {
        [$class, $student] = $this->seedClass("X Demo {$this->key}", "Siswa {$this->key}");
        DB::table('classes')->insert(['name' => "XI Demo {$this->key}", 'created_at' => now(), 'updated_at' => now()]);
        DB::table('teaching_assignments')->insert(['user_id' => $this->teacher->id, 'class_id' => $class, 'start_date' => '2026-01-01']);
        $this->actingAs($this->operator, 'web');

        $this->get(route('admin.kelas.show', $class))->assertOk()->assertSeeText('Pengaturan kelas')->assertSeeText('Hapus kelas');
        $this->patch(route('admin.kelas.update', $class), ['class_name' => "xi demo {$this->key}"])->assertSessionHasErrors('class_name');
        $this->patch(route('admin.kelas.update', $class), ['class_name' => "X-A Demo {$this->key}"])->assertRedirect(route('admin.kelas.show', $class));
        $this->assertDatabaseHas('classes', ['id' => $class, 'name' => "X-A Demo {$this->key}"]);

        $this->delete(route('admin.kelas.destroy', $class))->assertRedirect(route('admin.kelas.index'));
        $this->assertDatabaseMissing('classes', ['id' => $class]);
        $this->assertDatabaseHas('students', ['id' => $student, 'name' => "Siswa {$this->key}", 'setup_key' => null]);
        $this->assertDatabaseMissing('class_memberships', ['class_id' => $class]);
        $this->assertDatabaseMissing('teaching_assignments', ['class_id' => $class]);
    }

    public function test_deleting_class_preserves_student_identity_for_reassignment_and_leaves_other_class_intact(): void
    {
        $name = "Siswa {$this->key}";
        $nis = '00'.$this->key;
        [$class, $student] = $this->seedClass("Kelas duplikat {$this->key}", $name, $nis);
        [$other, $peer, $peerMembership] = $this->seedClass("Kelas tujuan {$this->key}", "Teman {$this->key}");
        $assignment = DB::table('teaching_assignments')->insertGetId(['user_id' => $this->teacher->id, 'class_id' => $other, 'start_date' => '2026-01-01']);
        $this->actingAs($this->operator, 'web');

        $this->delete(route('admin.kelas.destroy', $class))->assertSessionHas('success');
        $this->assertDatabaseHas('students', ['id' => $student, 'name' => $name, 'setup_key' => 'NIS-'.$nis]);
        $this->assertDatabaseHas('class_memberships', ['id' => $peerMembership, 'student_id' => $peer, 'class_id' => $other]);
        $this->assertDatabaseHas('teaching_assignments', ['id' => $assignment, 'class_id' => $other]);

        $this->post(route('admin.kelas.students.store', $other), ['name' => $name, 'nis' => $nis, 'start_date' => '2026-01-02'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('class_memberships', ['student_id' => $student, 'class_id' => $other]);
        $this->get(route('admin.kelas.show', $other))->assertOk()->assertSeeText('Data induk siswa tetap tersimpan.');
    }

    public function test_class_and_subject_used_by_a_schedule_cannot_be_deleted(): void
    {
        [$class, $student, $membership] = $this->seedClass("X Jadwal {$this->key}", "Siswa {$this->key}");
        $subject = DB::table('subjects')->insertGetId(['name' => "Mapel {$this->key}", 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $schedule = $this->seedSchedule($class, $subject);
        $assignment = DB::table('teaching_assignments')->insertGetId(['user_id' => $this->teacher->id, 'class_id' => $class, 'start_date' => '2026-01-01']);
        $this->actingAs($this->operator, 'web')->from(route('admin.kelas.show', $class));

        $this->delete(route('admin.kelas.destroy', $class))->assertSessionHas('error');
        $this->delete(route('admin.kelas.subjects.destroy', $subject))->assertSessionHas('error');
        $this->assertDatabaseHas('classes', ['id' => $class]);
        $this->assertDatabaseHas('subjects', ['id' => $subject]);
        $this->assertDatabaseHas('schedules', ['id' => $schedule, 'class_id' => $class]);
        $this->assertDatabaseHas('class_memberships', ['id' => $membership, 'student_id' => $student, 'class_id' => $class]);
        $this->assertDatabaseHas('teaching_assignments', ['id' => $assignment, 'class_id' => $class]);
    }

    public function test_operator_renames_and_deletes_an_unused_subject(): void
    {
        $subject = DB::table('subjects')->insertGetId(['name' => "Mapel {$this->key}", 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->operator, 'web')->from(route('admin.kelas.subjects'));

        $this->get(route('admin.kelas.subjects'))->assertOk()->assertSeeText('Hapus mapel');
        $this->put(route('admin.kelas.subjects.update', $subject), ['name' => "Biologi {$this->key}"])->assertSessionHas('success');
        $this->assertDatabaseHas('subjects', ['id' => $subject, 'name' => "Biologi {$this->key}"]);
        $this->delete(route('admin.kelas.subjects.destroy', $subject))->assertSessionHas('success');
        $this->assertDatabaseMissing('subjects', ['id' => $subject]);
    }

    public function test_operator_edits_and_deletes_a_student(): void
    {
        [$class, $student, $membership] = $this->seedClass("X Siswa {$this->key}", "Siswa A {$this->key}", '9001');
        $this->seedClass("X Lain {$this->key}", "Siswa B {$this->key}", '9002');
        $this->actingAs($this->operator, 'web');

        $this->get(route('admin.kelas.students.edit', [$class, $membership]))->assertOk()->assertSee('value="9001"', false);
        $this->from(route('admin.kelas.students.edit', [$class, $membership]))
            ->patch(route('admin.kelas.students.update', [$class, $membership]), ['name' => "Siswa A {$this->key}", 'nis' => '9002'])
            ->assertSessionHasErrors('nis');
        $this->patch(route('admin.kelas.students.update', [$class, $membership]), ['name' => "Siswa Baru {$this->key}", 'nis' => '9003'])
            ->assertRedirect(route('admin.kelas.show', $class));
        $this->assertDatabaseHas('students', ['id' => $student, 'name' => "Siswa Baru {$this->key}", 'setup_key' => 'NIS-9003']);

        $this->delete(route('admin.kelas.students.purge', [$class, $membership]))->assertRedirect(route('admin.kelas.show', $class));
        $this->assertDatabaseMissing('students', ['id' => $student]);
        $this->assertDatabaseMissing('class_memberships', ['id' => $membership]);
    }

    public function test_student_with_attendance_history_cannot_be_deleted(): void
    {
        [$class, $student, $membership] = $this->seedClass("X Hadir {$this->key}", "Siswa {$this->key}");
        $subject = DB::table('subjects')->insertGetId(['name' => "Mapel {$this->key}", 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $meeting = DB::table('meetings')->insertGetId(['schedule_id' => $this->seedSchedule($class, $subject), 'teacher_id' => $this->teacher->id,
            'class_id' => $class, 'subject_id' => $subject, 'date' => '2026-01-05', 'start_time' => '08:00', 'end_time' => '09:00', 'period' => '1']);
        DB::table('meeting_rosters')->insert(['meeting_id' => $meeting, 'student_id' => $student]);
        $record = ['meeting_id' => $meeting, 'student_id' => $student, 'recorded_by' => $this->teacher->id, 'status' => 'present'];
        DB::table('attendance_records')->insert($record);
        $this->actingAs($this->operator, 'web');

        $this->delete(route('admin.kelas.destroy', $class))->assertSessionHas('error');
        $this->assertDatabaseHas('classes', ['id' => $class]);
        $this->assertDatabaseHas('meetings', ['id' => $meeting, 'class_id' => $class]);
        $this->assertDatabaseHas('meeting_rosters', ['meeting_id' => $meeting, 'student_id' => $student]);
        $this->assertDatabaseHas('attendance_records', $record);
        $this->get(route('admin.kelas.students.edit', [$class, $membership]))->assertOk()->assertSeeText('sudah punya riwayat absensi')->assertDontSee(route('admin.kelas.students.purge', [$class, $membership]));
        $this->from(route('admin.kelas.show', $class))->delete(route('admin.kelas.students.purge', [$class, $membership]))->assertSessionHas('error');
        $this->assertDatabaseHas('students', ['id' => $student]);
    }

    public function test_teachers_cannot_edit_or_delete_class_data(): void
    {
        [$class, , $membership] = $this->seedClass("X Guru {$this->key}", "Siswa {$this->key}");
        $this->actingAs($this->teacher, 'web');

        $this->patch(route('admin.kelas.update', $class), ['class_name' => 'Ganti'])->assertForbidden();
        $this->delete(route('admin.kelas.destroy', $class))->assertForbidden();
        $this->delete(route('admin.kelas.students.purge', [$class, $membership]))->assertForbidden();
        $this->assertDatabaseHas('classes', ['id' => $class]);
    }
}
