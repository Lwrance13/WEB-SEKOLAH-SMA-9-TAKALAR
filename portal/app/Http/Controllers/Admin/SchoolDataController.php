<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Attendance\ImportFailed;
use App\Attendance\SchoolDataImport;
use App\Attendance\SchoolRoster;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SchoolDataController
{
    public function __construct(private SchoolRoster $roster)
    {
    }

    public function index(Request $request): Response
    {
        $today = SchoolRoster::today();
        $classes = DB::table('classes')->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $students = $this->upcoming(DB::table('class_memberships'), $today)
            ->groupBy('class_id')->selectRaw('class_id, count(*) as total')->pluck('total', 'class_id');
        $teachers = $this->upcoming(DB::table('teaching_assignments as ta'), $today, 'ta.')
            ->join('users', 'users.id', '=', 'ta.user_id')->orderBy('users.name')
            ->get(['ta.class_id', 'users.name'])->groupBy('class_id');
        $subjectCount = DB::table('subjects')->where('is_active', true)->count();

        return $this->page($request, 'admin.classes.index', compact('classes', 'students', 'teachers', 'subjectCount'));
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $name = $this->name($request, 'name', 100);

        return $this->attempt(fn () => $this->roster->createClass($name),
            fn (int $id) => to_route('admin.kelas.show', $id)->with('success', "Kelas {$name} dibuat. Tambahkan siswa dan guru."),
            fn ($message) => to_route('admin.kelas.index')->withErrors(['name' => $message])->withInput());
    }

    public function show(Request $request, string $id): Response
    {
        $class = DB::table('classes')->where('id', $id)->first(['id', 'name']) ?? abort(404);
        $today = SchoolRoster::today();
        $students = $this->upcoming(DB::table('class_memberships as cm'), $today, 'cm.')->where('cm.class_id', $class->id)
            ->join('students', 'students.id', '=', 'cm.student_id')->orderBy('students.name')->orderBy('students.id')
            ->get(['cm.id', 'cm.start_date', 'students.name', 'students.setup_key']);
        $teachers = $this->upcoming(DB::table('teaching_assignments as ta'), $today, 'ta.')->where('ta.class_id', $class->id)
            ->join('users', 'users.id', '=', 'ta.user_id')->orderBy('users.name')
            ->get(['ta.id', 'ta.start_date', 'users.name', 'users.email']);
        $available = DB::table('users')->join('user_permissions as up', 'up.user_id', '=', 'users.id')
            ->where('up.permission', 'manage-attendance')
            ->whereNotIn('users.id', $this->upcoming(DB::table('teaching_assignments'), $today)->where('class_id', $class->id)->select('user_id'))
            ->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']);

        return $this->page($request, 'admin.classes.show', compact('class', 'students', 'teachers', 'available', 'today'));
    }

    public function addStudent(Request $request, string $id): RedirectResponse
    {
        $classId = $this->classId($id);
        $data = $request->validate(['name' => 'required|string|max:255', 'nis' => 'nullable|string|max:20', 'start_date' => $this->dateRule()],
            [], ['name' => 'nama siswa', 'nis' => 'NIS', 'start_date' => 'tanggal berlaku']);
        try {
            $name = SchoolRoster::cleanName($data['name']);
            $nis = SchoolRoster::cleanNis($data['nis'] ?? '');
        } catch (DomainException $e) {
            return back()->withErrors(['name' => 'Nama atau NIS: '.$e->getMessage()])->withInput();
        }

        return $this->attempt(fn () => $this->roster->addStudent($classId, $name, $nis, $data['start_date']),
            fn (string $result) => back()->with('success', match ($result) {
                'same' => "{$name} sudah ada di kelas ini.",
                'moved' => "{$name} dipindahkan ke kelas ini.",
                default => "{$name} ditambahkan.",
            }),
            fn ($message) => back()->withErrors(['name' => $message])->withInput());
    }

    public function removeStudent(string $id, string $membership): RedirectResponse
    {
        $classId = $this->classId($id);

        return $this->attempt(fn () => $this->roster->endPeriod('class_memberships', (int) $membership, $classId),
            fn () => back()->with('success', 'Siswa dikeluarkan dari kelas mulai hari ini. Riwayat absensinya tetap tersimpan.'),
            fn ($message) => back()->with('error', $message));
    }

    public function assignTeacher(Request $request, string $id): RedirectResponse
    {
        $classId = $this->classId($id);
        $data = $request->validate(['user_id' => 'required|integer', 'start_date' => $this->dateRule()],
            ['user_id.required' => 'Pilih guru.'], ['start_date' => 'tanggal berlaku']);

        return $this->attempt(fn () => $this->roster->assignTeacher((int) $data['user_id'], $classId, $data['start_date']),
            fn (bool $new) => back()->with('success', $new ? 'Guru ditugaskan. Kelas ini langsung muncul di halaman guru.' : 'Guru sudah ditugaskan di kelas ini.'),
            fn ($message) => back()->withErrors(['user_id' => $message])->withInput());
    }

    public function endAssignment(string $id, string $assignment): RedirectResponse
    {
        $classId = $this->classId($id);

        return $this->attempt(fn () => $this->roster->endPeriod('teaching_assignments', (int) $assignment, $classId),
            fn () => back()->with('success', 'Penugasan guru diakhiri. Guru tidak lagi melihat kelas ini.'),
            fn ($message) => back()->with('error', $message));
    }

    public function updateClass(Request $request, string $id): RedirectResponse
    {
        $classId = $this->classId($id);
        $name = $this->name($request, 'class_name', 100);

        return $this->attempt(fn () => $this->roster->renameClass($classId, $name),
            fn () => to_route('admin.kelas.show', $classId)->with('success', "Nama kelas diubah menjadi {$name}."),
            fn ($message) => back()->withErrors(['class_name' => $message])->withInput());
    }

    public function destroyClass(string $id): RedirectResponse
    {
        $class = DB::table('classes')->where('id', $id)->first(['id', 'name']) ?? abort(404);

        return $this->attempt(fn () => $this->roster->deleteClass((int) $class->id),
            fn () => to_route('admin.kelas.index')->with('success', "Kelas {$class->name} dihapus."),
            fn ($message) => back()->with('error', $message));
    }

    public function editStudent(Request $request, string $id, string $membership): Response
    {
        $class = DB::table('classes')->where('id', $id)->first(['id', 'name']) ?? abort(404);
        $student = $this->membershipStudent($class->id, $membership);
        $student->nis = str_starts_with((string) $student->setup_key, 'NIS-') ? substr($student->setup_key, 4) : '';
        $student->has_attendance = DB::table('meeting_rosters')->where('student_id', $student->id)->exists();

        return $this->page($request, 'admin.classes.student', compact('class', 'student', 'membership'));
    }

    public function updateStudent(Request $request, string $id, string $membership): RedirectResponse
    {
        $student = $this->membershipStudent($this->classId($id), $membership);
        $data = $request->validate(['name' => 'required|string|max:255', 'nis' => 'nullable|string|max:20'], [], ['name' => 'nama siswa', 'nis' => 'NIS']);
        try {
            $name = SchoolRoster::cleanName($data['name']);
            $nis = SchoolRoster::cleanNis($data['nis'] ?? '');
        } catch (DomainException $e) {
            return back()->withErrors(['name' => 'Nama atau NIS: '.$e->getMessage()])->withInput();
        }

        return $this->attempt(fn () => $this->roster->updateStudent((int) $student->id, $name, $nis),
            fn () => to_route('admin.kelas.show', $id)->with('success', "Data {$name} disimpan."),
            fn ($message) => back()->withErrors(['nis' => $message])->withInput());
    }

    public function destroyStudent(string $id, string $membership): RedirectResponse
    {
        $student = $this->membershipStudent($this->classId($id), $membership);

        return $this->attempt(fn () => $this->roster->deleteStudent((int) $student->id),
            fn () => to_route('admin.kelas.show', $id)->with('success', "{$student->name} dihapus."),
            fn ($message) => back()->with('error', $message));
    }

    public function subjects(Request $request): Response
    {
        $subjects = DB::table('subjects')->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active']);

        return $this->page($request, 'admin.classes.subjects', compact('subjects'));
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $name = $this->name($request, 'name', 100);

        return $this->attempt(fn () => $this->roster->addSubject($name),
            fn (bool $new) => $new ? back()->with('success', "Mapel {$name} ditambahkan.")
                : back()->withErrors(['name' => "Mapel {$name} sudah ada."])->withInput(),
            fn ($message) => back()->with('error', $message));
    }

    public function toggleSubject(string $id): RedirectResponse
    {
        $subject = DB::table('subjects')->where('id', $id)->first(['id', 'name', 'is_active']) ?? abort(404);
        DB::table('subjects')->where('id', $subject->id)->update(['is_active' => ! $subject->is_active, 'updated_at' => now()]);

        return back()->with('success', $subject->is_active
            ? "Mapel {$subject->name} dinonaktifkan. Jadwal lama tetap ada, tetapi guru tidak bisa memilihnya untuk jadwal baru."
            : "Mapel {$subject->name} diaktifkan lagi.");
    }

    public function updateSubject(Request $request, string $id): RedirectResponse
    {
        $subjectId = (int) (DB::table('subjects')->where('id', $id)->value('id') ?? abort(404));
        $field = "subject_{$subjectId}";
        $request->merge([$field => $request->input('name')]);
        $name = $this->name($request, $field, 100);

        return $this->attempt(fn () => $this->roster->renameSubject($subjectId, $name),
            fn () => back()->with('success', "Nama mapel diubah menjadi {$name}."),
            fn ($message) => back()->with('error', $message));
    }

    public function destroySubject(string $id): RedirectResponse
    {
        $subject = DB::table('subjects')->where('id', $id)->first(['id', 'name']) ?? abort(404);

        return $this->attempt(fn () => $this->roster->deleteSubject((int) $subject->id),
            fn () => back()->with('success', "Mapel {$subject->name} dihapus."),
            fn ($message) => back()->with('error', $message));
    }

    public function importForm(Request $request): Response
    {
        return $this->page($request, 'admin.classes.import', ['today' => SchoolRoster::today()]);
    }

    public function import(Request $request, SchoolDataImport $importer): RedirectResponse
    {
        $data = $request->validate(['file' => 'required|file|max:2048', 'start_date' => $this->dateRule()],
            ['file.required' => 'Pilih berkas Excel atau CSV.', 'file.max' => 'Ukuran berkas maksimal 2 MB.', 'file.uploaded' => 'Berkas gagal diunggah. Ukuran maksimal 2 MB.'],
            ['start_date' => 'tanggal berlaku']);
        $file = $data['file'];
        try {
            $result = $importer->handle($file->getRealPath(), $file->getClientOriginalExtension(), $data['start_date']);
        } catch (ImportFailed $failed) {
            $errors = array_slice($failed->errors, 0, 30);
            if (count($failed->errors) > 30) {
                $errors[] = 'Dan '.(count($failed->errors) - 30).' kesalahan lain. Perbaiki yang di atas lalu unggah ulang.';
            }

            return to_route('admin.kelas.import')->withErrors(['file' => $errors])->withInput($request->only('start_date'))
                ->with('error', 'Tidak ada data yang disimpan. Perbaiki berkas lalu unggah ulang.');
        } catch (QueryException $error) {
            Log::error('Impor data kelas gagal.', ['sqlstate' => $error->getCode()]);

            return to_route('admin.kelas.import')->with('error', 'Impor belum disimpan karena database sibuk. Silakan coba lagi.');
        }

        return to_route('admin.kelas.import')->with('success', 'Impor selesai. Data langsung dipakai di halaman guru.')->with('import_result', $result);
    }

    public function template(): StreamedResponse
    {
        return $this->downloadWorkbook('templat-data-kelas.xlsx');
    }

    public function export(): StreamedResponse
    {
        $date = SchoolRoster::today();

        return $this->downloadWorkbook("data-kelas-{$date}.xlsx", $this->roster->exportRows($date));
    }

    private function downloadWorkbook(string $filename, array $rows = []): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheets = [
            'Siswa' => ['Nama siswa', 'Kelas', 'NIS'],
            'Guru' => ['Email guru', 'Kelas'],
            'Mapel' => ['Mata pelajaran'],
        ];
        $book->removeSheetByIndex(0);
        foreach ($sheets as $title => $headers) {
            $sheet = $book->createSheet()->setTitle($title);
            foreach ($headers as $i => $header) {
                $sheet->setCellValueExplicit([$i + 1, 1], $header, DataType::TYPE_STRING);
                $sheet->getColumnDimensionByColumn($i + 1)->setWidth($i === 0 ? 34 : 18);
            }
            $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
            if ($title === 'Siswa') {
                $sheet->getStyle('C:C')->getNumberFormat()->setFormatCode('@');
            }
            foreach ($rows[$title] ?? [] as $r => $values) {
                foreach ($values as $c => $value) {
                    if ($value !== null) {
                        $sheet->setCellValueExplicit([$c + 1, $r + 2], $value, DataType::TYPE_STRING);
                    }
                }
            }
        }
        $help = $book->createSheet()->setTitle('Petunjuk');
        foreach ([
            'Isi data di bawah baris judul. Jangan ubah atau hapus baris judul.',
            'Siswa: Nama siswa dan Kelas wajib. NIS disarankan agar siswa yang pindah kelas dikenali sebagai orang yang sama.',
            'Guru: email harus sama dengan akun guru di menu Akun pengguna.',
            'Mapel: satu mata pelajaran per baris.',
            'Kelas yang belum ada akan dibuat otomatis. Lembar yang kosong boleh dibiarkan.',
            'Jika ada satu baris salah, tidak ada data yang disimpan. Perbaiki baris yang disebutkan lalu unggah ulang.',
        ] as $i => $line) {
            $help->setCellValueExplicit([1, $i + 1], $line, DataType::TYPE_STRING);
        }
        $help->getColumnDimension('A')->setWidth(110);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(static function () use ($book): void {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function attempt(callable $work, callable $done, callable $failed): RedirectResponse
    {
        try {
            $result = DB::transaction($work, 3);
        } catch (DomainException $e) {
            return $failed($e->getMessage());
        } catch (QueryException $error) {
            Log::error('Data kelas gagal disimpan.', ['sqlstate' => $error->getCode()]);

            return $failed('Perubahan belum disimpan. Silakan coba lagi.');
        }

        return $done($result);
    }

    private function name(Request $request, string $field, int $max): string
    {
        $request->validate([$field => "required|string|max:{$max}"], [], [$field => 'nama']);
        try {
            return SchoolRoster::cleanName($request->input($field), $max);
        } catch (DomainException $e) {
            throw ValidationException::withMessages([$field => 'Nama: '.$e->getMessage()]);
        }
    }

    private function classId(string $id): int
    {
        return (int) (DB::table('classes')->where('id', $id)->value('id') ?? abort(404));
    }

    private function membershipStudent(int $classId, string $membership): object
    {
        return DB::table('class_memberships as cm')->join('students', 'students.id', '=', 'cm.student_id')
            ->where('cm.id', $membership)->where('cm.class_id', $classId)
            ->first(['students.id', 'students.name', 'students.setup_key']) ?? abort(404);
    }

    private function dateRule(): array
    {
        return ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];
    }

    private function upcoming($query, string $today, string $prefix = '')
    {
        return $query->where(fn ($q) => $q->whereNull($prefix.'end_date')->orWhere($prefix.'end_date', '>=', $today));
    }

    private function page(Request $request, string $view, array $data): Response
    {
        $data['operator'] = $request->user();

        return response()->view($view, $data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
