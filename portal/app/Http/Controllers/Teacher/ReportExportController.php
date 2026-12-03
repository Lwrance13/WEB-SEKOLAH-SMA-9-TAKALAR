<?php

declare(strict_types=1);

namespace App\Http\Controllers\Teacher;

use App\Attendance\ReportExporter;
use App\Attendance\TeacherReport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ReportExportController
{
    private const TYPES = ['xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf'];
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

    public function __construct(private readonly TeacherReport $reports, private readonly ReportExporter $exporter) {}

    public function __invoke(Request $request, string $format): Response
    {
        abort_unless(isset(self::TYPES[$format]), 404, 'Format ekspor tidak tersedia.');
        $user = $request->user('web');
        abort_if($user === null, 401, 'Silakan masuk terlebih dahulu.');
        try {
            $report = $this->reports->forRequest($user, $request->query());
            // Tidak mengirim header unduhan atau byte parsial sebelum penulis selesai dan temp dibersihkan.
            $bytes = $this->exporter->render($format, $report);
        } catch (HttpExceptionInterface|AuthorizationException $denied) {
            throw $denied; // Pertahankan 403/404/422 dari policy dan filter yang sama dengan layar rekap.
        } catch (Throwable) {
            // Pesan pustaka/SQL bisa memuat nama, binding, dan path. Jangan tampilkan atau log payload itu.
            return response('Ekspor rekap gagal. Silakan coba lagi.', 503, self::PRIVATE_HEADERS + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response($bytes, 200, self::PRIVATE_HEADERS + [
            'Content-Type' => self::TYPES[$format],
            'Content-Disposition' => 'attachment; filename="rekap-kehadiran.'.$format.'"',
        ]);
    }
}