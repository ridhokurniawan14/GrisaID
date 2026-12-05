<?php

namespace App\Support;

use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Impor beban mengajar dari Excel: Kelas | Guru (kode atau nama) | Mapel | Jam per minggu | Pola blok (opsional). */
final class AssignmentImporter
{
    private const MAX_ROWS = 2000;

    /** @return array{created: int, updated: int, errors: list<string>, newSubjects: list<string>} */
    public function import(string $path, Semester $sem, bool $autoSubject, bool $dryRun): array
    {
        $book = IOFactory::load($path);
        $rows = ($book->getSheetByName('Beban') ?? $book->getSheet(0))->toArray(null, true, false, false);
        $matcher = new TeacherMatcher();

        $classes = Classroom::query()->where('academic_year_id', $sem->academic_year_id)->get()->mapWithKeys(fn ($c) => [TeacherMatcher::norm((string) $c->name) => $c->id]);
        $subjects = [];
        foreach (Subject::query()->get() as $s) {
            foreach ([$s->name, $s->short_name, $s->code] as $k) {
                if ($k) {
                    $subjects[TeacherMatcher::norm((string) $k)] = $s->id;
                }
            }
        }

        $created = $updated = 0;
        $errors = [];
        $newSubjects = [];

        foreach (array_slice($rows, 1, self::MAX_ROWS) as $i => $r) {
            $line = $i + 2;
            [$kelas, $guru, $mapel, $jam, $pola] = [trim((string) ($r[0] ?? '')), trim((string) ($r[1] ?? '')), trim((string) ($r[2] ?? '')), $r[3] ?? null, trim((string) ($r[4] ?? ''))];

            if ($kelas === '' && $guru === '' && $mapel === '') {
                continue;
            }
            if (str_starts_with(mb_strtolower($kelas), '(contoh)')) {
                continue;
            }

            $classId = $classes[TeacherMatcher::norm($kelas)] ?? null;
            if (! $classId) { $errors[] = "Baris {$line}: kelas \"{$kelas}\" tidak ada di tahun ajaran ini"; continue; }

            [$teacherId, $err] = $matcher->find($guru);
            if (! $teacherId) { $errors[] = "Baris {$line}: {$err}"; continue; }

            if (! is_numeric($jam) || (int) $jam < 1 || (int) $jam > 20 || (float) $jam != (int) $jam) { $errors[] = "Baris {$line}: jam per minggu harus angka 1–20"; continue; }
            $jam = (int) $jam;

            if ($pola !== '' && ScheduleSolver::splitHours($jam, $pola) !== array_map('intval', explode('+', $pola))) { $errors[] = "Baris {$line}: pola blok \"{$pola}\" harus berjumlah {$jam} (mis. 2+2)"; continue; }

            $key = TeacherMatcher::norm($mapel);
            $subjectId = $subjects[$key] ?? null;
            if (! $subjectId) {
                if (! $autoSubject || $mapel === '') { $errors[] = "Baris {$line}: mapel \"{$mapel}\" belum ada di menu Mata Pelajaran"; continue; }
                $newSubjects[$key] = $mapel;
                if (! $dryRun) {
                    $subjectId = Subject::query()->create(['name' => mb_substr($mapel, 0, 120), 'is_active' => true])->id;
                    $subjects[$key] = $subjectId;
                } else {
                    $subjectId = 0;
                }
            }

            $exists = $subjectId ? TeachingAssignment::query()->where(['semester_id' => $sem->id, 'classroom_id' => $classId, 'subject_id' => $subjectId])->exists() : false;

            if (! $dryRun) {
                TeachingAssignment::query()->updateOrCreate(
                    ['semester_id' => $sem->id, 'classroom_id' => $classId, 'subject_id' => $subjectId],
                    ['teacher_id' => $teacherId, 'hours' => $jam, 'blocks' => $pola !== '' ? $pola : null],
                );
            }

            $exists ? $updated++ : $created++;
        }

        return ['created' => $created, 'updated' => $updated, 'errors' => $errors, 'newSubjects' => array_values($newSubjects)];
    }
}
