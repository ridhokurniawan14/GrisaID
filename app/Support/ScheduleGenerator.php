<?php

namespace App\Support;

use App\Models\BellPattern;
use App\Models\Classroom;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use App\Models\TeacherScheduleRule;
use App\Models\TeachingAssignment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Penghubung database ↔ ScheduleSolver: menyusun masukan, menjalankan, menyimpan hasil sementara, lalu menerapkannya ke jadwal. */
final class ScheduleGenerator
{
    /** @return array{days: array<int, list<int>>, map: array<int, array<int, int>>, cap: array<int, int>} */
    public static function layout(): array
    {
        $patterns = BellPattern::query()->with('periods')->get();
        $days = $map = $cap = [];

        foreach (array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5])) as $iso) {
            $pattern = $patterns->first(fn (BellPattern $p): bool => in_array($iso, array_map('intval', $p->days ?? []), true));
            $segs = [];
            $run = 0;
            $pos = 0;

            foreach ($pattern?->periods ?? [] as $p) {
                if ($p->is_break) {
                    if ($run > 0) {
                        $segs[] = $run;
                    }
                    $run = 0;

                    continue;
                }
                $map[$iso][$pos++] = $p->id;
                $run++;
            }

            if ($run > 0) {
                $segs[] = $run;
            }

            $days[$iso] = $segs;
            $cap[$iso] = $pos;
        }

        return ['days' => array_filter($days), 'map' => $map, 'cap' => $cap];
    }

    private static function key(int $userId): string
    {
        return 'schedgen.'.$userId;
    }

    /** Pemeriksaan sebelum membuat jadwal. @return array{classes: list<array>, teachers: list<array>, noLoad: list<string>, totals: array<string, int>} */
    public static function diagnostics(Semester $sem): array
    {
        $layout = self::layout();
        $capWeek = array_sum($layout['cap']);
        $rules = TeacherScheduleRule::query()->get()->keyBy('teacher_id');
        $as = TeachingAssignment::query()->with(['classroom', 'teacher'])->where('semester_id', $sem->id)->get();

        $classes = $as->groupBy('classroom_id')->map(fn ($g) => ['name' => $g->first()->classroom?->name ?? '?', 'hours' => (int) $g->sum('hours')])
            ->filter(fn (array $c): bool => $c['hours'] > $capWeek)->values()->all();

        $teachers = [];
        foreach ($as->groupBy('teacher_id') as $tid => $g) {
            $r = $rules[$tid] ?? null;
            $off = array_map('intval', $r?->off_days ?? []);
            $avail = 0;
            foreach ($layout['cap'] as $iso => $n) {
                if (! in_array($iso, $off, true)) {
                    $avail += $r?->max_per_day ? min($n, (int) $r->max_per_day) : $n;
                }
            }
            $hours = (int) $g->sum('hours');
            if ($hours > $avail) {
                $teachers[] = ['name' => $g->first()->teacher?->full_name ?? '?', 'hours' => $hours, 'avail' => $avail];
            }
        }

        $without = Classroom::query()->where('academic_year_id', $sem->academic_year_id)->whereNotIn('id', $as->pluck('classroom_id')->unique())->orderBy('name')->pluck('name')->all();

        return [
            'classes' => $classes, 'teachers' => $teachers, 'noLoad' => $without,
            'totals' => ['assignments' => $as->count(), 'hours' => (int) $as->sum('hours'), 'capacity' => $capWeek, 'classes' => $as->pluck('classroom_id')->unique()->count()],
        ];
    }

    /** @return array<string, mixed> ringkasan hasil (hasil lengkap disimpan di cache untuk diterapkan) */
    public static function run(Semester $sem, string $mode, int $seed, float $limit, int $userId): array
    {
        $layout = self::layout();
        $posOf = array_map(fn (array $m): array => array_flip($m), $layout['map']);
        $assignments = TeachingAssignment::query()->with(['classroom', 'subject', 'teacher'])->where('semester_id', $sem->id)->get();

        $fixed = [];
        $done = [];

        if ($mode === 'keep') {
            foreach (ScheduleEntry::query()->where('semester_id', $sem->id)->get() as $e) {
                $pos = $posOf[$e->day][$e->bell_period_id] ?? null;
                if ($pos === null) {
                    continue;
                }
                $fixed[] = [$e->classroom_id, $e->teacher_id, $e->day, $pos];
                $k = $e->classroom_id.'|'.$e->subject_id.'|'.$e->teacher_id;
                $done[$k] = ($done[$k] ?? 0) + 1;
            }
        }

        $input = [];
        $byId = $assignments->keyBy('id');

        foreach ($assignments as $a) {
            $rem = $a->hours - ($done[$a->classroom_id.'|'.$a->subject_id.'|'.$a->teacher_id] ?? 0);
            if ($rem > 0) {
                $input[$a->id] = ['class' => $a->classroom_id, 'teacher' => $a->teacher_id, 'blocks' => ScheduleSolver::splitHours($rem, $rem === $a->hours ? $a->blocks : null), 'heavy' => $a->hours >= 4, 'par' => $a->subject?->allow_parallel ? $a->subject_id : null];
            }
        }

        $rules = TeacherScheduleRule::query()->get()->mapWithKeys(fn ($r) => [$r->teacher_id => ['off' => array_map('intval', $r->off_days ?? []), 'max' => $r->max_per_day ?: null]])->all();

        @set_time_limit((int) $limit + 30);
        $res = (new ScheduleSolver($layout['days'], $input, $rules, $fixed))->solve($seed, $limit);

        $rows = [];
        foreach ($res['placements'] as [$aid, $day, $start, $len]) {
            $a = $byId[$aid];
            for ($p = $start; $p < $start + $len; $p++) {
                $rows[] = ['classroom_id' => $a->classroom_id, 'day' => $day, 'bell_period_id' => $layout['map'][$day][$p], 'subject_id' => $a->subject_id, 'teacher_id' => $a->teacher_id];
            }
        }

        $unplaced = collect($res['unplaced'])->map(function (array $u) use ($byId, $layout, $rules): array {
            $a = $byId[$u[0]];
            $r = $rules[$a->teacher_id] ?? [];
            $avail = 0;
            foreach ($layout['cap'] as $iso => $n) {
                if (! in_array($iso, $r['off'] ?? [], true)) {
                    $avail += ($r['max'] ?? null) ? min($n, $r['max']) : $n;
                }
            }

            return ['class' => $a->classroom?->name, 'subject' => $a->subject?->label(), 'teacher' => $a->teacher?->full_name, 'hours' => $u[1],
                'hint' => 'Tidak ada jam yang cocok: kelas/guru sudah terisi. Kurangi beban guru, longgarkan hari libur/maks jam harian, atau pecah blok jadi lebih kecil.'.($avail < 20 ? ' (jam tersedia guru ini hanya '.$avail.'/minggu)' : '')];
        })->values()->all();

        $summary = [
            'complete' => $res['complete'], 'placed_hours' => count($rows), 'unplaced' => $unplaced, 'unplaced_hours' => array_sum(array_column($unplaced, 'hours')),
            'iterations' => $res['iterations'], 'mode' => $mode, 'semester_id' => $sem->id, 'at' => now()->toDateTimeString(),
        ];

        Cache::put(self::key($userId), $summary + ['rows' => $rows], 3600);
        unset($summary['rows']);

        return $summary;
    }

    /** @return array<string, mixed>|null ringkasan hasil terakhir milik pengguna (tanpa baris) */
    public static function pending(int $userId): ?array
    {
        $r = Cache::get(self::key($userId));

        if (! $r) {
            return null;
        }
        unset($r['rows']);

        return $r;
    }

    public static function discard(int $userId): void
    {
        Cache::forget(self::key($userId));
    }

    /** Terapkan hasil ke tabel jadwal. @return int jumlah jam (baris) yang ditulis */
    public static function apply(int $userId): int
    {
        $r = Cache::get(self::key($userId));
        abort_unless($r, 404, 'Hasil sudah kedaluwarsa. Buat ulang.');

        DB::transaction(function () use ($r): void {
            if ($r['mode'] === 'replace') {
                ScheduleEntry::query()->where('semester_id', $r['semester_id'])->delete();
            }

            $now = now();
            foreach (array_chunk($r['rows'], 500) as $chunk) {
                ScheduleEntry::query()->insert(array_map(fn (array $x): array => $x + ['semester_id' => $r['semester_id'], 'created_at' => $now, 'updated_at' => $now], $chunk));
            }
        });

        self::discard($userId);

        return count($r['rows']);
    }
}
