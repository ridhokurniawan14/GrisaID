<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/** PDF rekap ketidakhadiran siswa per mapel (dari jurnal guru), A4 tegak berkop sekolah. */
final class JournalRecapPdf
{
    /** @param list<array<string, mixed>> $groups */
    public static function make(array $groups, string $semester): string
    {
        set_time_limit(120);

        $pdf = Pdf::loadView('pdf-journal-recap', ['groups' => $groups, 'semester' => $semester, 'brand' => GateReportPdf::brand()])->setPaper('a4', 'portrait');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 120, $canvas->get_height() - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.42, 0.45, 0.5]);

        return $pdf->output();
    }
}
