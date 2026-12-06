<?php

namespace App\Support;

use App\Models\Teacher;
use App\Models\TeachingJournal;
use Barryvdh\DomPDF\Facade\Pdf;

/** PDF jurnal mengajar satu guru (A4 mendatar, kop sekolah, tanda tangan guru & kepala sekolah). Null bila tidak ada jurnal. */
final class JournalPdf
{
    public static function make(string $teacherId, string $from, string $to, string $principal, string $principalNip, string $teacherNip): ?string
    {
        $teacher = Teacher::query()->find($teacherId);
        $rows = TeachingJournal::query()->with(['classroom', 'subject', 'absences.student'])->where('teacher_id', $teacherId)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('date')->orderBy('jam_from')->get();

        if (! $teacher || $rows->isEmpty()) {
            return null;
        }

        set_time_limit(120);

        $pdf = Pdf::loadView('pdf-journal', [
            'teacher' => $teacher, 'rows' => $rows, 'from' => $from, 'to' => $to, 'brand' => GateReportPdf::brand(),
            'principal' => trim($principal), 'principalNip' => trim($principalNip), 'teacherNip' => trim($teacherNip),
        ])->setPaper('a4', 'landscape');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 120, $canvas->get_height() - 24, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.42, 0.45, 0.5]);

        return $pdf->output();
    }
}
