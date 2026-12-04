<?php

declare(strict_types=1);

namespace App\Attendance;

use DomainException;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Impor data kelas dari Excel/CSV. Jenis lembar dikenali dari baris judul:
 * siswa (Nama siswa, Kelas, NIS), guru (Email guru, Kelas), mapel (Mata pelajaran).
 * Semua baris diperiksa dulu; satu kesalahan membatalkan seluruh impor.
 */
final class SchoolDataImport
{
    public const MAX_ROWS = 2000;

    private const HEADERS = [
        'student' => ['name' => ['nama', 'namasiswa', 'namalengkap', 'namapesertadidik'], 'class' => ['kelas', 'rombel', 'rombonganbelajar'], 'nis' => ['nis', 'nisn', 'nomorinduk', 'nipd']],
        'teacher' => ['email' => ['email', 'emailguru'], 'class' => ['kelas', 'rombel', 'rombonganbelajar']],
        'subject' => ['name' => ['matapelajaran', 'mapel', 'namamapel']],
    ];

    public function __construct(private SchoolRoster $roster)
    {
    }

    /**
     * @return array{counts: array<string,int>, skipped: list<string>}
     * @throws ImportFailed
     */
    public function handle(string $path, string $extension, string $date): array
    {
        [$batches, $skipped] = $this->parse($this->load($path, strtolower($extension)));

        $counts = array_fill_keys(['class_new', 'student_new', 'student_moved', 'student_same', 'teacher_new', 'teacher_same', 'subject_new', 'subject_same'], 0);
        try {
            DB::transaction(function () use ($batches, $date, &$counts): void {
                $counts = array_map(static fn () => 0, $counts);
                $classes = [];
                $class = function (string $name) use (&$classes, &$counts): int {
                    $key = mb_strtolower($name);
                    if (! isset($classes[$key])) {
                        [$classes[$key], $new] = $this->roster->findOrCreateClass($name);
                        $counts['class_new'] += (int) $new;
                    }

                    return $classes[$key];
                };
                foreach ($batches['subject'] as [$where, $row]) {
                    $this->at($where, function () use ($row, &$counts): void {
                        ++$counts[$this->roster->addSubject($row['name']) ? 'subject_new' : 'subject_same'];
                    });
                }
                foreach ($batches['student'] as [$where, $row]) {
                    $this->at($where, function () use ($row, $class, $date, &$counts): void {
                        ++$counts['student_'.$this->roster->addStudent($class($row['class']), $row['name'], $row['nis'], $date)];
                    });
                }
                foreach ($batches['teacher'] as [$where, $row]) {
                    $this->at($where, function () use ($row, $class, $date, &$counts): void {
                        $userId = DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower($row['email'])])->value('id');
                        if ($userId === null) {
                            throw new DomainException("akun {$row['email']} belum ada. Buat dulu di Akun pengguna.");
                        }
                        ++$counts[$this->roster->assignTeacher((int) $userId, $class($row['class']), $date) ? 'teacher_new' : 'teacher_same'];
                    });
                }
            }, 3);
        } catch (DomainException $e) {
            throw new ImportFailed([$e->getMessage()]);
        }

        return ['counts' => $counts, 'skipped' => $skipped];
    }

    private function at(string $where, callable $work): void
    {
        try {
            $work();
        } catch (DomainException $e) {
            throw new DomainException("{$where}: {$e->getMessage()}");
        }
    }

    private function load(string $path, string $extension): Spreadsheet
    {
        $reader = match ($extension) {
            'xlsx' => new Xlsx(),
            'xls' => new Xls(),
            'csv', 'txt' => new Csv(),
            default => throw new ImportFailed(['Gunakan berkas .xlsx, .xls, atau .csv.']),
        };
        if ($reader instanceof Xlsx && ! class_exists(\ZipArchive::class)) {
            throw new ImportFailed(['Server belum mendukung .xlsx. Di Excel pilih Simpan Sebagai → CSV, lalu unggah berkas CSV.']);
        }
        if ($reader instanceof Csv) {
            $reader->setInputEncoding(Csv::guessEncoding($path, 'Windows-1252'));
            $reader->setDelimiter($this->csvDelimiter($path));
        }
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        try {
            return $reader->load($path);
        } catch (Throwable) {
            throw new ImportFailed(['Berkas tidak dapat dibaca. Pastikan berkas dari Excel tidak rusak atau terkunci kata sandi.']);
        }
    }

    private function csvDelimiter(string $path): string
    {
        $handle = fopen($path, 'rb');
        $line = (string) fgets($handle);
        fclose($handle);

        return substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
    }

    /** @return array{0: array<string, list<array{0:string,1:array}>>, 1: list<string>} */
    private function parse(Spreadsheet $book): array
    {
        $batches = ['student' => [], 'teacher' => [], 'subject' => []];
        $errors = $skipped = [];
        $seen = [];
        $total = 0;
        foreach ($book->getWorksheetIterator() as $sheet) {
            $title = $sheet->getTitle();
            $rows = $this->rows($sheet);
            if ($rows === []) {
                continue;
            }
            $headerLine = array_key_first($rows);
            [$type, $columns] = $this->detect($rows[$headerLine]);
            if ($type === null) {
                $skipped[] = "Lembar {$title} dilewati karena judul kolomnya tidak dikenali.";
                continue;
            }
            foreach ($rows as $line => $cells) {
                if ($line === $headerLine) {
                    continue;
                }
                if (++$total > self::MAX_ROWS) {
                    throw new ImportFailed(['Maksimal '.self::MAX_ROWS.' baris data per impor. Bagi berkas menjadi beberapa bagian.']);
                }
                $where = "Lembar {$title} baris {$line}";
                try {
                    $row = $this->row($type, $columns, $cells);
                    $key = match ($type) {
                        'student' => $row['nis'] !== null ? 'nis:'.$row['nis'] : 'name:'.mb_strtolower($row['class'].'|'.$row['name']),
                        'teacher' => 'teacher:'.mb_strtolower($row['email'].'|'.$row['class']),
                        'subject' => 'subject:'.mb_strtolower($row['name']),
                    };
                    if (isset($seen[$key])) {
                        throw new DomainException(match ($type) {
                            'student' => $row['nis'] !== null ? "NIS {$row['nis']} ganda, sama dengan {$seen[$key]}." : "nama {$row['name']} ganda di kelas yang sama ({$seen[$key]}). Isi kolom NIS untuk membedakan.",
                            default => "data ganda, sama dengan {$seen[$key]}.",
                        });
                    }
                    $seen[$key] = "baris {$line}";
                    $batches[$type][] = [$where, $row];
                } catch (DomainException $e) {
                    $errors[] = "{$where}: {$e->getMessage()}";
                }
            }
        }
        if ($errors !== []) {
            throw new ImportFailed($errors);
        }
        if ($total === 0) {
            throw new ImportFailed(['Tidak ada baris data. Gunakan templat dan isi di bawah baris judul.']);
        }

        return [$batches, $skipped];
    }

    /** @return array<int, list<string>> baris tidak kosong, berindeks nomor baris Excel */
    private function rows(Worksheet $sheet): array
    {
        $rows = [];
        $maxRow = min($sheet->getHighestDataRow(), self::MAX_ROWS + 50);
        $maxCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 10);
        for ($r = 1; $r <= $maxRow; ++$r) {
            $cells = [];
            for ($c = 1; $c <= $maxCol; ++$c) {
                $cell = $sheet->getCell([$c, $r]);
                // Rumus tidak dihitung ulang; pakai nilai terakhir yang disimpan Excel.
                $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
                // NIS yang tersimpan sebagai angka tidak boleh menjadi 1.0E+9 atau 12345.0.
                if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
                    $value = (string) (int) $value;
                }
                $cells[] = is_scalar($value) ? trim((string) $value) : '';
            }
            if (implode('', $cells) !== '') {
                $rows[$r] = $cells;
            }
        }
        if ($sheet->getHighestDataRow() > $maxRow) {
            throw new ImportFailed(['Maksimal '.self::MAX_ROWS.' baris data per impor. Bagi berkas menjadi beberapa bagian.']);
        }

        return $rows;
    }

    /** @return array{0: ?string, 1: array<string,int>} */
    private function detect(array $header): array
    {
        $normalized = array_map(static fn ($h) => preg_replace('/[^a-z]/', '', strtolower($h)), $header);
        foreach (self::HEADERS as $type => $fields) {
            $columns = [];
            foreach ($fields as $field => $aliases) {
                foreach ($normalized as $i => $h) {
                    if (in_array($h, $aliases, true)) {
                        $columns[$field] = $i;
                        break;
                    }
                }
            }
            $required = array_diff(array_keys($fields), ['nis']);
            if (array_diff($required, array_keys($columns)) === [] && count($columns) === count(array_unique($columns))) {
                return [$type, $columns];
            }
        }

        return [null, []];
    }

    private function row(string $type, array $columns, array $cells): array
    {
        $get = static fn (string $field) => isset($columns[$field]) ? ($cells[$columns[$field]] ?? '') : '';

        return match ($type) {
            'student' => [
                'name' => $this->field('nama siswa', fn () => SchoolRoster::cleanName($get('name'))),
                'class' => $this->field('kelas', fn () => SchoolRoster::cleanName($get('class'), 100)),
                'nis' => SchoolRoster::cleanNis($get('nis')),
            ],
            'teacher' => [
                'email' => filter_var($get('email'), FILTER_VALIDATE_EMAIL) !== false ? $get('email')
                    : throw new DomainException('email guru tidak sah.'),
                'class' => $this->field('kelas', fn () => SchoolRoster::cleanName($get('class'), 100)),
            ],
            'subject' => ['name' => $this->field('mata pelajaran', fn () => SchoolRoster::cleanName($get('name'), 100))],
        };
    }

    private function field(string $label, callable $clean): string
    {
        try {
            return $clean();
        } catch (DomainException $e) {
            throw new DomainException("kolom {$label}: {$e->getMessage()}");
        }
    }
}
