<?php

namespace App\Support;

use App\Models\AcademicEvent;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Berkas contoh impor kalender akademik: lembar "Agenda" (kolom + pilihan dropdown + 2 contoh) dan lembar "Petunjuk". */
final class AcademicEventTemplate
{
    public static function download(): StreamedResponse
    {
        $labels = collect(AcademicEvent::TYPES)->pluck('label')->all();

        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle('Agenda');
        $ws->fromArray([['Nama agenda', 'Jenis', 'Mulai', 'Sampai', 'Tidak efektif', 'Keterangan']], null, 'A1');
        $ws->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF4F46E5']],
        ]);

        $examples = [
            ['(contoh) Penilaian Tengah Semester Ganjil', 'Ujian / penilaian', '2026-10-05', '2026-10-09', 'Tidak', 'Baris contoh ini diabaikan saat impor'],
            ['(contoh) Libur Semester Ganjil', 'Libur sekolah', '2026-12-28', '2027-01-09', 'Ya', ''],
        ];

        foreach ($examples as $i => $e) {
            $r = $i + 2;
            $ws->setCellValue("A{$r}", $e[0]);
            $ws->setCellValue("B{$r}", $e[1]);
            $ws->setCellValue("C{$r}", Date::PHPToExcel(strtotime($e[2])));
            $ws->setCellValue("D{$r}", Date::PHPToExcel(strtotime($e[3])));
            $ws->setCellValue("E{$r}", $e[4]);
            $ws->setCellValue("F{$r}", $e[5]);
        }

        $ws->getStyle('C2:D500')->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        $list = function (string $range, string $items) use ($ws): void {
            $dv = new DataValidation();
            $dv->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)
                ->setShowDropDown(true)->setShowErrorMessage(true)->setErrorTitle('Pilihan tidak dikenal')->setError('Pilih dari daftar.')
                ->setFormula1('"'.$items.'"');
            $ws->setDataValidation($range, $dv);
        };
        $list('B2:B500', implode(',', $labels));
        $list('E2:E500', 'Ya,Tidak');

        foreach (['A' => 44, 'B' => 22, 'C' => 14, 'D' => 14, 'E' => 15, 'F' => 40] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->freezePane('A2');

        $help = $book->createSheet()->setTitle('Petunjuk');
        $lines = [
            ['Petunjuk pengisian Kalender Akademik'],
            ['1. Satu baris = satu agenda. Isi di lembar "Agenda" mulai baris 2. Baris yang namanya diawali "(contoh)" diabaikan — boleh dihapus.'],
            ['2. Nama agenda wajib (maks. 150 huruf).'],
            ['3. Jenis wajib, pilih dari dropdown: '.implode(', ', $labels).'.'],
            ['4. Mulai wajib. Sampai boleh kosong bila hanya satu hari. Tanggal ditulis 31/12/2026 (hari/bulan/tahun) atau 2026-12-31; sel berformat tanggal Excel juga boleh.'],
            ['5. Tidak efektif: isi Ya bila absensi tidak dihitung pada tanggal itu (tidak ada alpa). Kosong = otomatis Ya untuk Libur nasional/sekolah, selain itu Tidak.'],
            ['6. Keterangan boleh kosong.'],
            ['7. Mengunggah berkas yang sama dua kali aman: agenda dengan nama dan tanggal yang sama dilewati.'],
            ['8. Gunakan "Periksa saja" saat impor untuk melihat hasil/kesalahan tanpa menyimpan. Baris yang benar tetap disimpan, baris yang salah dilaporkan beserta nomor barisnya.'],
            ['9. Maksimal 1000 baris per berkas. Contoh libur semester atau PTS/PAS: lihat dua baris contoh di lembar Agenda.'],
        ];
        $help->fromArray($lines);
        $help->getColumnDimension('A')->setWidth(130);
        $help->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $help->getStyle('A2:A10')->getAlignment()->setWrapText(true);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
        }, 'template-kalender-akademik.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
