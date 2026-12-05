<?php

namespace App\Support;

use App\Models\TeacherScheduleRule;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Impor kode guru dari Excel: Kode | Nama guru. */
final class TeacherCodeImporter
{
    /** @return array{saved: int, errors: list<string>} */
    public function import(string $path, bool $dryRun): array
    {
        $book = IOFactory::load($path);
        $rows = ($book->getSheetByName('Kode guru') ?? $book->getSheet(0))->toArray(null, true, false, false);
        $matcher = new TeacherMatcher();
        $saved = 0;
        $errors = [];
        $seen = [];

        foreach (array_slice($rows, 1, 1000) as $i => $r) {
            $line = $i + 2;
            $code = trim((string) ($r[0] ?? ''));
            $name = trim((string) ($r[1] ?? ''));

            if ($code === '') {
                continue; // tanpa kode = dilewati
            }
            if (mb_strlen($code) > 12) { $errors[] = "Baris {$line}: kode lebih dari 12 huruf"; continue; }
            if (isset($seen[mb_strtolower($code)])) { $errors[] = "Baris {$line}: kode \"{$code}\" dobel di berkas"; continue; }
            $seen[mb_strtolower($code)] = true;

            [$id, $err] = $matcher->find($name);
            if (! $id) { $errors[] = "Baris {$line}: {$err}"; continue; }

            $clash = TeacherScheduleRule::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)])->where('teacher_id', '!=', $id)->exists();
            if ($clash) { $errors[] = "Baris {$line}: kode \"{$code}\" sudah dipakai guru lain"; continue; }

            if (! $dryRun) {
                TeacherScheduleRule::query()->updateOrCreate(['teacher_id' => $id], ['code' => $code]);
            }
            $saved++;
        }

        return ['saved' => $saved, 'errors' => $errors];
    }
}
