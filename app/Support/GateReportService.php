<?php

namespace App\Support;

use App\Models\AcademicYear;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rekap absensi gerbang per kelas.
 *  - Hari sekolah = tanggal pada hari sekolah (config grisa.school_days, bawaan Senin–Jumat) yang punya minimal satu siswa tercatat hadir/terlambat di seluruh sekolah.
 *  - Alpa = hari sekolah tanpa catatan apa pun (hadir/terlambat/sakit/izin) untuk siswa tersebut.
 */
final class GateReportService
{
    /** @return array{from: string, to: string, school_days: int, classes: list<array<string, mixed>>} */
    public static function build(string $from, string $to, ?int $classId = null): array
    {
        $to = min($to, now()->toDateString());
        if ($from > $to) {
            $from = $to;
        }

        $days = DB::table('gate_attendances')->whereIn('status', ['hadir', 'terlambat'])->whereBetween('date', [$from, $to])
            ->distinct()->pluck('date')->map(fn($d) => substr((string) $d, 0, 10))
            ->filter(fn($d) => self::isSchoolDay($d))->values();
        $schoolDays = $days->count();

        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $year) {
            return ['from' => $from, 'to' => $to, 'school_days' => $schoolDays, 'classes' => []];
        }

        $classes = DB::table('classrooms')->where('academic_year_id', $year->id)
            ->when($classId, fn($q) => $q->where('id', $classId))->orderBy('name')->get(['id', 'name']);

        $homeroom = DB::table('homeroom_assignments as h')->join('teachers as t', 't.id', '=', 'h.teacher_id')
            ->whereIn('h.classroom_id', $classes->pluck('id'))->get(['h.classroom_id', 't.name', 't.front_title', 't.back_title'])
            ->mapWithKeys(fn($t) => [$t->classroom_id => trim(trim(($t->front_title ? $t->front_title . ' ' : '') . $t->name) . ($t->back_title ? ', ' . $t->back_title : ''))]);

        $students = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->whereIn('e.classroom_id', $classes->pluck('id'))->where('e.academic_year_id', $year->id)->whereNull('s.deleted_at')
            ->orderBy('s.full_name')->get(['e.classroom_id', 's.id', 's.full_name', 's.nisn']);

        $records = $schoolDays === 0 ? collect() : DB::table('gate_attendances')->whereIn('student_id', $students->pluck('id'))
            ->whereBetween('date', [$from, $to])->get(['student_id', 'date', 'status'])
            ->filter(fn($r) => $days->contains(substr((string) $r->date, 0, 10)))->groupBy('student_id');

        $out = $classes->map(function ($c) use ($students, $records, $schoolDays, $homeroom) {
            $rows = $students->where('classroom_id', $c->id)->map(function ($s) use ($records, $schoolDays) {
                $r = $records->get($s->id, collect());
                $n = fn(string $st) => $r->where('status', $st)->count();
                $hadir = $n('hadir');
                $late = $n('terlambat');
                $sakit = $n('sakit');
                $izin = $n('izin');

                return [
                    'name' => $s->full_name,
                    'nisn' => $s->nisn,
                    'class' => null,
                    'hadir' => $hadir,
                    'terlambat' => $late,
                    'sakit' => $sakit,
                    'izin' => $izin,
                    'alpa' => max(0, $schoolDays - $r->count()),
                    'pct' => $schoolDays ? (int) round(($hadir + $late) / $schoolDays * 100) : 0,
                ];
            })->values();

            $sum = fn(string $k) => $rows->sum($k);
            $slots = $schoolDays * $rows->count();

            return [
                'id' => $c->id,
                'name' => $c->name,
                'homeroom' => $homeroom[$c->id] ?? null,
                'count' => $rows->count(),
                'hadir' => $sum('hadir'),
                'terlambat' => $sum('terlambat'),
                'sakit' => $sum('sakit'),
                'izin' => $sum('izin'),
                'alpa' => $sum('alpa'),
                'pct' => $slots ? (int) round(($sum('hadir') + $sum('terlambat')) / $slots * 100) : 0,
                'students' => $rows->map(fn($r) => $r + ['class' => $c->name])->all(),
            ];
        })->values()->all();

        return ['from' => $from, 'to' => $to, 'school_days' => $schoolDays, 'classes' => $out];
    }

    /** Hari sekolah menurut config('grisa.school_days') (ISO: 1=Senin … 7=Minggu; bawaan Senin–Jumat). */
    public static function isSchoolDay(string $date): bool
    {
        $days = array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5]));
        $day = Carbon::parse($date);

        return in_array($day->dayOfWeekIso, $days, true) && ! \App\Models\AcademicEvent::isHoliday($day->toDateString());
    }

    /** @return list<array<string, mixed>> */
    public static function topAlpa(array $report, int $limit = 10): array
    {
        return collect($report['classes'])->flatMap(fn($c) => $c['students'])
            ->filter(fn($s) => $s['alpa'] > 0)->sortByDesc('alpa')->take($limit)->values()->all();
    }
}
