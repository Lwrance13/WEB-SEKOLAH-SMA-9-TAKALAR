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
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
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
}
