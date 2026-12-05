<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\TeacherScheduleRule;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Berkas contoh Excel: beban mengajar dan kode guru. */
final class ScheduleTemplates
{
    private static function head($ws, string $range): void
    {
        $ws->getStyle($range)->applyFromArray(['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF4F46E5']]]);
    }

    private static function stream(Spreadsheet $book, string $name): StreamedResponse
    {
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book): void { (new Xlsx($book))->save('php://output'); }, $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function assignments(): StreamedResponse
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle('Beban');
        $ws->fromArray([['Kelas', 'Guru (kode atau nama)', 'Mapel', 'Jam per minggu', 'Pola blok (opsional)']], null, 'A1');
        self::head($ws, 'A1:E1');
        $ws->fromArray([['(contoh) X TJKT 1', 'IN', 'Bahasa Indonesia', 4, '2+2'], ['(contoh) X TJKT 1', 'Ridho Kurniawan', 'Informatika', 2, '']], null, 'A2');
        foreach (['A' => 22, 'B' => 30, 'C' => 38, 'D' => 16, 'E' => 22] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->freezePane('A2');

        // daftar kelas + guru sebagai rujukan
        $ref = $book->createSheet()->setTitle('Daftar');
        $year = Semester::current()?->academic_year_id ?? AcademicYear::query()->where('is_active', true)->value('id');
        $classes = Classroom::query()->where('academic_year_id', $year)->orderBy('name')->pluck('name')->all();
        $ref->setCellValue('A1', 'Kelas'); $ref->setCellValue('C1', 'Kode'); $ref->setCellValue('D1', 'Guru');
        self::head($ref, 'A1:D1');
        foreach ($classes as $i => $n) {
            $ref->setCellValue('A'.($i + 2), $n);
        }
        $codes = TeacherScheduleRule::query()->pluck('code', 'teacher_id');
        foreach (Teacher::query()->where('status', 'aktif')->orderBy('name')->get() as $i => $t) {
            $ref->setCellValue('C'.($i + 2), (string) ($codes[$t->id] ?? ''));
            $ref->setCellValue('D'.($i + 2), $t->full_name);
        }
        foreach (['A' => 22, 'C' => 10, 'D' => 42] as $c => $w) {
            $ref->getColumnDimension($c)->setWidth($w);
        }

        if ($classes) {
            $dv = new DataValidation();
            $dv->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)->setError('Pilih kelas dari daftar.')
                ->setFormula1('Daftar!$A$2:$A$'.(count($classes) + 1));
            $ws->setDataValidation('A2:A1000', $dv);
        }

        $help = $book->createSheet()->setTitle('Petunjuk');
        $help->fromArray([
            ['Petunjuk pengisian Beban Mengajar'],
            ['1. Satu baris = satu mapel di satu kelas, diajar satu guru. Isi di lembar "Beban" mulai baris 2; baris "(contoh)" diabaikan.'],
            ['2. Kelas: pilih dari daftar (sesuai tahun ajaran aktif).'],
            ['3. Guru: tulis KODE guru (mis. IN) bila sudah diisi di menu Kode & Ketersediaan Guru, atau NAMA guru. Gelar/tanda baca diabaikan. Lembar "Daftar" memuat kode & nama guru.'],
            ['4. Mapel: nama atau singkatan seperti di menu Mata Pelajaran. Bila mapel belum ada, centang "Buat mapel baru otomatis" saat impor.'],
            ['5. Jam per minggu: angka 1–20 (jam pelajaran yang tertulis di jadwal, bukan menit).'],
            ['6. Pola blok (opsional): cara memecah jam, mis. 4 jam → 2+2; 6 jam → 3+3. Jumlahnya harus sama dengan jam per minggu. Kosong = otomatis (≤3 jam satu blok; 4 jam = 2+2; lebih = 3+3+sisa).'],
            ['7. Mengunggah lagi aman: kelas+mapel yang sama diperbarui (guru/jam/pola), bukan digandakan.'],
            ['8. Setelah semua beban masuk, buka menu Pembuat Jadwal untuk membuat jadwal otomatis.'],
        ]);
        $help->getColumnDimension('A')->setWidth(140);
        $help->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $help->getStyle('A2:A9')->getAlignment()->setWrapText(true);

        return self::stream($book, 'template-beban-mengajar.xlsx');
    }

    public static function codes(): StreamedResponse
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle('Kode guru');
        $ws->fromArray([['Kode', 'Nama guru']], null, 'A1');
        self::head($ws, 'A1:B1');
        $codes = TeacherScheduleRule::query()->pluck('code', 'teacher_id');
        $r = 2;
        foreach (Teacher::query()->where('status', 'aktif')->orderBy('name')->get() as $t) {
            $ws->setCellValue("A{$r}", (string) ($codes[$t->id] ?? ''));
            $ws->setCellValue("B{$r}", $t->full_name);
            $r++;
        }
        $ws->getColumnDimension('A')->setWidth(12);
        $ws->getColumnDimension('B')->setWidth(48);
        $ws->freezePane('A2');

        $help = $book->createSheet()->setTitle('Petunjuk');
        $help->fromArray([['Petunjuk'], ['Berkas ini sudah berisi semua guru aktif. Isi kolom Kode (maks. 12 huruf, unik, mis. IN, MT, KKT) lalu unggah kembali. Baris tanpa kode diabaikan.'], ['Nama harus sama dengan data guru; jangan ubah kolom Nama guru.']]);
        $help->getColumnDimension('A')->setWidth(120);
        $help->getStyle('A1')->getFont()->setBold(true);

        return self::stream($book, 'template-kode-guru.xlsx');
    }
}
