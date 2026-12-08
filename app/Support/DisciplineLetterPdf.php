<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/** Surat SP/DO siswa, A4 tegak berkop sekolah. */
final class DisciplineLetterPdf
{
    /** @param  array<string, mixed>  $data */
    public static function make(array $data): string
    {
        $pdf = Pdf::loadView('pdf-discipline-letter', $data + ['brand' => GateReportPdf::brand()])->setPaper('a4', 'portrait');

        return $pdf->output();
    }
}
