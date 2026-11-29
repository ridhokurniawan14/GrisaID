<?php

namespace App\Support;

use App\Models\SchoolSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Membuat PDF laporan absensi gerbang (A4, kop sekolah, TTD petugas). Dipakai panel admin GrisaID dan API GrisaKAD. */
final class GateReportPdf
{
    /** @param array<string, mixed> $report hasil GateReportService::build() */
    public static function make(array $report, string $officer, string $officerNip, bool $withSummary, string $printedBy): string
    {
        set_time_limit(180);
        ini_set('memory_limit', '1024M');

        $pdf = Pdf::loadView('pdf-gate-report', [
            'report' => $report,
            'brand' => self::brand(),
            'officer' => trim($officer),
            'officerNip' => trim($officerNip),
            'withSummary' => $withSummary,
            'printedBy' => $printedBy,
        ])->setPaper('a4', 'portrait');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 120, $canvas->get_height() - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.42, 0.45, 0.5]);

        return $pdf->output();
    }

    /** @return array{name: string, address: string, phone: string, city: string, logo: ?string} */
    public static function brand(): array
    {
        try {
            $s = SchoolSetting::current();
            $logo = null;
            if ($s->logo_path && Storage::disk('public')->exists($s->logo_path)) {
                $logo = 'data:' . Storage::disk('public')->mimeType($s->logo_path) . ';base64,' . base64_encode(Storage::disk('public')->get($s->logo_path));
            }

            return ['name' => (string) $s->name, 'address' => (string) $s->address, 'phone' => (string) $s->phone, 'city' => (string) $s->city, 'logo' => $logo];
        } catch (\Throwable) {
            return ['name' => 'SMK PGRI 1 Giri Banyuwangi', 'address' => '', 'phone' => '', 'city' => '', 'logo' => null];
        }
    }
}
