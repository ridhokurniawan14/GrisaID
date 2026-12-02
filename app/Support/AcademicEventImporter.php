<?php

namespace App\Support;

use App\Models\AcademicEvent;
use DateTime;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Impor agenda kalender akademik dari Excel (format: lihat AcademicEventTemplate). Baris valid disimpan, baris salah dilaporkan. */
final class AcademicEventImporter
{
    private const MAX_ROWS = 1000;

    /** @return array<string, string> alias (huruf kecil) => kunci jenis */
    private static function types(): array
    {
        $map = ['nasional' => 'libur_nasional', 'libur' => 'libur_nasional', 'sekolah' => 'libur_sekolah', 'ujian' => 'ujian', 'penilaian' => 'ujian', 'kegiatan' => 'kegiatan',
            'rapor' => 'rapor', 'lain' => 'lainnya', 'lain-lain' => 'lainnya'];

        foreach (AcademicEvent::TYPES as $key => $t) {
            $map[mb_strtolower($t['label'])] = $key;
            $map[$key] = $key;
            $map[str_replace('_', ' ', $key)] = $key;
        }

        return $map;
    }

    /** @return array{created: int, skipped: int, errors: list<string>} */
    public function import(string $path, bool $dryRun): array
    {
        $sheet = IOFactory::load($path)->getSheetByName('Agenda') ?? IOFactory::load($path)->getSheet(0);
        $rows = $sheet->toArray(null, true, false, false); // nilai mentah: tanggal Excel tetap berupa angka seri (tidak ambigu)
        $types = self::types();

        $created = 0;
        $skipped = 0;
        $errors = [];
        $batch = []; // agenda yang akan dibuat pada berkas ini (untuk memeriksa tabrakan saat "periksa saja")

        foreach (array_slice($rows, 1, self::MAX_ROWS) as $i => $r) {
            $line = $i + 2;
            $title = trim((string) ($r[0] ?? ''));

            if ($title === '' || str_starts_with(mb_strtolower($title), '(contoh)')) {
                continue;
            }

            $type = $types[mb_strtolower(trim((string) ($r[1] ?? '')))] ?? null;
            $start = $this->date($r[2] ?? null);
            $end = ($r[3] ?? '') === '' || $r[3] === null ? $start : $this->date($r[3]);

            if ($type === null) { $errors[] = "Baris {$line}: jenis \"".trim((string) ($r[1] ?? ''))."\" tidak dikenal (pilih dari daftar)"; continue; }
            if ($start === null) { $errors[] = "Baris {$line}: tanggal mulai kosong/tidak valid"; continue; }
            if ($end === null) { $errors[] = "Baris {$line}: tanggal sampai tidak valid"; continue; }
            if ($end < $start) { $errors[] = "Baris {$line}: tanggal sampai sebelum tanggal mulai"; continue; }
            if (mb_strlen($title) > 150) { $errors[] = "Baris {$line}: nama agenda lebih dari 150 huruf"; continue; }

            $raw = mb_strtolower(trim((string) ($r[4] ?? '')));
            $holiday = $raw === '' ? AcademicEvent::TYPES[$type]['holiday'] : in_array($raw, ['ya', 'y', '1', 'true', 'iya'], true);

            if ($raw !== '' && ! $holiday && ! in_array($raw, ['tidak', 't', 'n', '0', 'false', 'no'], true)) {
                $errors[] = "Baris {$line}: kolom \"Tidak efektif\" harus Ya atau Tidak";

                continue;
            }

            $note = trim((string) ($r[5] ?? '')) ?: null;

            if (AcademicEvent::query()->where('title', $title)->whereDate('start_date', $start)->whereDate('end_date', $end)->exists()) {
                $skipped++;

                continue;
            }

            if ($c = AcademicEvent::conflict($start, $end, $type, $holiday)) {
                $errors[] = "Baris {$line}: bertabrakan dengan \"{$c->title}\" ({$c->start_date->format('d/m/Y')} – {$c->end_date->format('d/m/Y')})";

                continue;
            }

            if ($dryRun) {
                foreach ($batch as [$bs, $be, $bt, $bh, $bn]) {
                    $clash = $bs <= $end && $be >= $start && (in_array($type, AcademicEvent::EXCLUSIVE, true) ? (in_array($bt, AcademicEvent::EXCLUSIVE, true) || $bh) : ($holiday && in_array($bt, AcademicEvent::EXCLUSIVE, true)));
                    if ($clash) {
                        $errors[] = "Baris {$line}: bertabrakan dengan \"{$bn}\" di berkas yang sama";

                        continue 2;
                    }
                }
                $batch[] = [$start, $end, $type, $holiday, $title];
            } else {
                AcademicEvent::query()->create(['title' => $title, 'type' => $type, 'start_date' => $start, 'end_date' => $end, 'is_holiday' => $holiday, 'description' => $note]);
            }

            $created++;
        }

        return compact('created', 'skipped', 'errors');
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) {
            return Date::excelToDateTimeObject((float) $v)->format('Y-m-d'); // angka seri tanggal Excel
        }

        $s = trim((string) $v);

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'd/m/y', 'j/n/y'] as $fmt) {
            $d = DateTime::createFromFormat('!'.$fmt, $s);
            $e = DateTime::getLastErrors();

            if ($d !== false && (! $e || ($e['warning_count'] === 0 && $e['error_count'] === 0))) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
