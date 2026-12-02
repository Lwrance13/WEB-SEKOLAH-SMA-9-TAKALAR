<?php

declare(strict_types=1);

namespace App\Attendance;

use Dompdf\Dompdf;
use Dompdf\Options;
use Generator;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class ReportExporter
{
    private const HEADINGS = ['Siswa', 'Kelas', 'Hadir', 'Izin', 'Sakit', 'Alpa', 'Belum dicatat', 'Total pertemuan'];
    private const EMPTY_MESSAGE = 'Belum ada data untuk periode ini. Data kosong tidak dianggap alpa.';

    /** Terima hanya hasil TeacherReport::forRequest; jangan ambil data atau hitung ulang absensi di sini. */
    public function render(string $format, array $report): string
    {
        $filters = $report['filters'];
        $summary = [
            'Periode (WITA)' => $filters['period'] === 'day' ? 'Harian: '.$filters['date'] : 'Bulanan: '.$filters['month'],
            'Kelas' => $filters['class_id'] === '' ? 'Semua kelas yang diampu'
                : $report['classes']->firstOrFail(fn (object $class) => (string) $class->id === $filters['class_id'])->name,
            'Pertemuan terjadwal' => $report['meetings']->count(),
            'Pertemuan sudah dicatat' => $report['meetings']->where('recorded', true)->count(),
        ];
        if ($report['rows']->isEmpty()) {
            $summary['Keterangan'] = self::EMPTY_MESSAGE;
        }

        return match ($format) {
            'xlsx' => $this->xlsx($summary, $this->rows($report['rows'])),
            'pdf' => $this->pdf($summary, $this->rows($report['rows'])),
            default => throw new InvalidArgumentException('Format ekspor tidak tersedia.'),
        };
    }

    private function rows(iterable $rows): Generator
    {
        foreach ($rows as $row) {
            yield [$row->student->name, $row->class_name, $row->counts['present'], $row->counts['excused'],
                $row->counts['sick'], $row->counts['absent'], $row->unrecorded, $row->total];
        }
    }

    private function writeLine(Worksheet $sheet, int $line, array $values): void
    {
        foreach ($values as $i => $value) {
            // Tidak memakai value binder: nama seperti =1+1 dan 001 tetap teks persis seperti di rekap.
            $sheet->setCellValueExplicit([$i + 1, $line], $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    }

    private function xlsx(array $summary, iterable $rows): string
    {
        $book = new Spreadsheet();
        $stream = fopen('php://memory', 'w+b');
        try {
            if ($stream === false) {
                throw new RuntimeException('Memori ekspor tidak tersedia.');
            }
            $sheet = $book->getActiveSheet()->setTitle('Rekap');
            $this->writeLine($sheet, 1, self::HEADINGS);
            $sheet->freezePane('C2');
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            $sheet->getDefaultColumnDimension()->setWidth(17);
            $sheet->getColumnDimension('A')->setWidth(38);
            $sheet->getColumnDimension('B')->setWidth(24);
            $line = 1;
            foreach ($rows as $row) {
                $this->writeLine($sheet, ++$line, $row);
            }
            $info = $book->createSheet()->setTitle('Ringkasan');
            $info->getColumnDimension('A')->setWidth(28);
            $info->getColumnDimension('B')->setWidth(72);
            $line = 0;
            foreach ($summary as $label => $value) {
                $this->writeLine($info, ++$line, [$label, $value]);
            }
            (new Xlsx($book))->setPreCalculateFormulas(false)->save($stream);
            rewind($stream);
            $bytes = stream_get_contents($stream);
            if ($bytes === false || $bytes === '') {
                throw new RuntimeException('Berkas Excel tidak tersedia.');
            }

            return $bytes;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            $book->disconnectWorksheets();
        }
    }

    private function pdf(array $summary, iterable $rows): string
    {
        // Dompdf dapat menulis metrik dan subset font. Jangan biarkan pustaka memakai vendor/, public/ atau temp bersama.
        $dir = storage_path('app/private/rekap-'.bin2hex(random_bytes(16)));
        if (!mkdir($dir, 0700)) {
            throw new RuntimeException('Direktori privat ekspor tidak tersedia.');
        }
        try {
            $options = new Options(['tempDir' => $dir, 'fontCache' => $dir, 'allowedProtocols' => ['file://'],
                'isRemoteEnabled' => false, 'isJavascriptEnabled' => false, 'isPhpEnabled' => false,
                'defaultFont' => 'DejaVu Sans']);
            $pdf = new Dompdf($options);
            $pdf->setPaper('A4', 'landscape');
            $pdf->loadHtml($this->html($summary, $rows), 'UTF-8');
            $pdf->render();
            $bytes = $pdf->output();
            if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-') || !str_ends_with(rtrim($bytes), '%%EOF')) {
                throw new RuntimeException('Berkas PDF tidak lengkap.');
            }

            return $bytes;
        } finally {
            // Hapus hanya direktori acak milik permintaan ini, termasuk subdirektori font.
            File::deleteDirectory($dir);
            clearstatcache(true, $dir);
            if (file_exists($dir)) {
                throw new RuntimeException('Berkas sementara ekspor belum dapat dibersihkan.');
            }
        }
    }

    private function html(array $summary, iterable $rows): string
    {
        $escape = static fn (string|int $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="id"><meta charset="utf-8"><title>Rekap kehadiran</title><style>
            @page { margin: 32pt } body { font: 10pt "DejaVu Sans", sans-serif; color: #172a3a }
            h1 { font-size: 17pt } p { margin: 3pt 0 } table { margin-top: 12pt; width: 100%; border-collapse: collapse; table-layout: fixed }
            th, td { padding: 5pt; border: 0.6pt solid #bac8cd; text-align: left; overflow-wrap: break-word }
            th { background: #e5eeef } th:first-child { width: 24% } th:nth-child(2) { width: 16% }
            </style><body><h1>Rekap kehadiran siswa</h1>';
        foreach ($summary as $label => $value) {
            $html .= '<p>'.$escape($label).': '.$escape($value).'</p>';
        }
        $html .= '<table><thead><tr>';
        foreach (self::HEADINGS as $heading) {
            $html .= '<th>'.$escape($heading).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>'.$escape($value).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table></body></html>';
    }
}