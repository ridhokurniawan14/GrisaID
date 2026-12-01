<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ekspor Excel kualitas data: (1) daftar satu pemeriksaan, (2) paket untuk operator Dapodik (siap + perlu dilengkapi). */
final class DataQualityExport
{
    private const WITH = ['guardians', 'currentEnrollment.classroom'];

    /** Daftar siswa untuk satu pemeriksaan. */
    public static function check(Builder $query, string $label): StreamedResponse
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle('Perlu dilengkapi');

        self::fill($ws, ['No', 'Nama', 'NISN', 'NIPD', 'Kelas', 'Tanggal lahir', 'Yang perlu dilengkapi'], $query->with(self::WITH)->orderBy('full_name'),
            fn ($s, $n) => [$n, $s->full_name, $s->nisn, $s->nis, $s->currentEnrollment?->classroom?->name, $s->birth_date?->format('d/m/Y'), implode(', ', DataQuality::missing($s))],
            [2, 3, 4], [6, 30, 14, 16, 12, 14, 48], "Masalah: {$label}");

        return self::send($book, 'kualitas-data-'.now()->format('Ymd').'.xlsx');
    }

    /** Dua lembar: data lengkap siap Dapodik + daftar yang masih perlu dilengkapi. */
    public static function dapodik(): StreamedResponse
    {
        $book = new Spreadsheet();
        $ready = $book->getActiveSheet()->setTitle('Siap Dapodik');

        $rel = fn ($s, string $r) => $s->guardians->first(fn ($g) => ($g->relation instanceof \BackedEnum ? $g->relation->value : (string) $g->relation) === $r);
        $primary = fn ($s) => $s->guardians->firstWhere('is_primary_contact', true)?->whatsapp ?: $s->guardians->first(fn ($g) => filled($g->whatsapp))?->whatsapp;

        self::fill($ready,
            ['No', 'Nama', 'JK', 'NISN', 'NIPD', 'Tempat Lahir', 'Tanggal Lahir', 'Alamat', 'Nama Ayah', 'Pekerjaan Ayah', 'Nama Ibu', 'Pekerjaan Ibu', 'Nama Wali', 'Kelas', 'HP Siswa', 'WA Orang Tua'],
            DataQuality::readyQuery()->with(self::WITH)->orderBy('full_name'),
            fn ($s, $n) => [$n, $s->full_name, $s->gender?->value ?? $s->gender, $s->nisn, $s->nis, $s->birth_place, $s->birth_date?->format('d/m/Y'), $s->address,
                $rel($s, 'ayah')?->name, $rel($s, 'ayah')?->occupation, $rel($s, 'ibu')?->name, $rel($s, 'ibu')?->occupation, $rel($s, 'wali')?->name,
                $s->currentEnrollment?->classroom?->name, $s->phone, $primary($s)],
            [3, 4, 14, 15], [5, 30, 5, 13, 16, 18, 14, 44, 24, 18, 24, 18, 22, 12, 15, 16], 'Data siswa aktif yang sudah lengkap (siap diberikan ke operator Dapodik)');

        $todo = $book->createSheet()->setTitle('Perlu dilengkapi');
        self::fill($todo, ['No', 'Nama', 'NISN', 'Kelas', 'Yang perlu dilengkapi'], DataQuality::issuesQuery()->with(self::WITH)->orderBy('full_name'),
            fn ($s, $n) => [$n, $s->full_name, $s->nisn, $s->currentEnrollment?->classroom?->name, implode(', ', DataQuality::missing($s))],
            [2], [5, 30, 14, 12, 60], 'Siswa aktif yang datanya belum lengkap (belum bisa disetor)');

        $book->setActiveSheetIndex(0);

        return self::send($book, 'data-siswa-dapodik-'.now()->format('Ymd').'.xlsx');
    }

    /**
     * @param  list<string>  $headers
     * @param  list<int>  $textCols  indeks kolom (1-based) yang ditulis sebagai teks (NISN/NIPD agar nol di depan tetap)
     * @param  list<int|float>  $widths
     */
    private static function fill(Worksheet $ws, array $headers, Builder $query, \Closure $row, array $textCols, array $widths, string $note): void
    {
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));

        $ws->setCellValue('A1', $note);
        $ws->mergeCells("A1:{$last}1");
        $ws->getStyle('A1')->getFont()->setItalic(true)->getColor()->setARGB('FF6B7280');
        $ws->fromArray([$headers], null, 'A3');

        $head = $ws->getStyle("A3:{$last}3");
        $head->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF4F46E5');
        $head->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $ws->getRowDimension(3)->setRowHeight(24);

        $r = 4;
        $n = 0;

        foreach ($query->lazy(200) as $s) {
            $n++;
            foreach ($row($s, $n) as $i => $v) {
                $coord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1).$r;
                $v = $v === null ? '' : (string) $v;

                if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true)) {
                    $v = "'".$v; // cegah dibaca sebagai rumus
                }

                $ws->setCellValueExplicit($coord, $v, DataType::TYPE_STRING);
            }
            $r++;
        }

        if ($n === 0) {
            $ws->setCellValue('A4', 'Tidak ada data.');
        }

        foreach ($widths as $i => $w) {
            $ws->getColumnDimensionByColumn($i + 1)->setWidth($w);
        }

        $ws->freezePane('C4');
        $ws->setAutoFilter("A3:{$last}".max(4, $r - 1));
        $ws->getStyle("A4:A".max(4, $r - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    private static function send(Spreadsheet $book, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
