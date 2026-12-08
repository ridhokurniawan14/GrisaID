<?php

namespace App\Support;

use App\Models\Semester;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;

/** Rekap sakit/izin/alpa per siswa dari jurnal guru dalam satu semester, lengkap dengan tanggal & keterangan. */
final class JournalRecap
{
    /**
     * @param  bool  $merge  true = gabungkan semua mapel & guru per kelas
     * @return list<array<string, mixed>>
     */
    public static function build(Semester $sem, ?string $teacherId = null, ?int $classroomId = null, ?int $subjectId = null, bool $merge = false): array
    {
        $jq = DB::table('teaching_journals as j')->where('j.semester_id', $sem->id)
            ->when($teacherId, fn ($q) => $q->where('j.teacher_id', $teacherId))
            ->when($classroomId, fn ($q) => $q->where('j.classroom_id', $classroomId))
            ->when($subjectId, fn ($q) => $q->where('j.subject_id', $subjectId));

        $meet = (clone $jq)->select('j.classroom_id', 'j.subject_id', 'j.teacher_id', DB::raw('count(*) as n'))->groupBy('j.classroom_id', 'j.subject_id', 'j.teacher_id')->get();
        $abs = (clone $jq)->join('journal_absences as a', 'a.journal_id', '=', 'j.id')->join('students as s', 's.id', '=', 'a.student_id')
            ->orderBy('j.date')->orderBy('j.jam_from')
            ->get(['j.date', 'j.classroom_id', 'j.subject_id', 'j.teacher_id', 'j.jam_from', 'j.jam_to', 'a.status', 'a.note', 's.id as sid', 's.full_name', 's.nisn']);

        $classes = DB::table('classrooms')->whereIn('id', $meet->pluck('classroom_id')->unique())->pluck('name', 'id');
        $subjects = DB::table('subjects')->whereIn('id', $meet->pluck('subject_id')->unique())->pluck('name', 'id');
        $teachers = Teacher::query()->whereIn('id', $meet->pluck('teacher_id')->unique())->get()->keyBy('id');

        $key = fn (object $r): string => $merge ? (string) $r->classroom_id : $r->classroom_id.'|'.$r->subject_id.'|'.$r->teacher_id;
        $groups = [];

        foreach ($meet as $m) {
            $k = $key($m);
            $groups[$k] ??= [
                'class_id' => (int) $m->classroom_id, 'class' => $classes[$m->classroom_id] ?? '-',
                'subject' => $merge ? 'Semua mapel' : ($subjects[$m->subject_id] ?? '-'),
                'teacher' => $merge ? null : ($teachers[$m->teacher_id]?->full_name ?? '-'),
                'meetings' => 0, 'students' => [], 'totals' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
            ];
            $groups[$k]['meetings'] += (int) $m->n;
        }

        foreach ($abs as $a) {
            $k = $key($a);
            if (! isset($groups[$k]) || ! in_array($a->status, ['sakit', 'izin', 'alpa'], true)) {
                continue;
            }
            $st = &$groups[$k]['students'][$a->sid];
            $st ??= ['name' => $a->full_name, 'nisn' => $a->nisn, 'sakit' => 0, 'izin' => 0, 'alpa' => 0, 'total' => 0, 'details' => []];
            $st[$a->status]++;
            $st['total']++;
            $st['details'][] = ['date' => (string) $a->date, 'jam' => $a->jam_from === $a->jam_to ? (string) $a->jam_from : $a->jam_from.'–'.$a->jam_to,
                'status' => $a->status, 'note' => $a->note, 'subject' => $merge ? ($subjects[$a->subject_id] ?? '-') : null];
            unset($st);
            $groups[$k]['totals'][$a->status]++;
        }

        foreach ($groups as &$g) {
            $g['students'] = collect($g['students'])->sortBy([['alpa', 'desc'], ['total', 'desc'], ['name', 'asc']])->values()->all();
        }
        unset($g);

        usort($groups, fn (array $x, array $y): int => [$x['class'], $x['subject']] <=> [$y['class'], $y['subject']]);

        return array_values($groups);
    }
}
