<?php

namespace App\Http\Controllers;

use App\Models\BellPattern;
use App\Models\Classroom;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Lembar cetak jadwal pelajaran: satu halaman A4 landscape per kelas atau per guru (cetak / simpan PDF dari browser).
 * Dibuka lewat URL bertanda tangan yang dibuat di halaman Jadwal Pelajaran (middleware "signed").
 */
class SchedulePrintController extends Controller
{
    public function show(Request $request, string $type)
    {
        $sem = Semester::query()->with('academicYear')->findOrFail((int) $request->query('semester'));
        $ids = array_filter(explode(',', (string) $request->query('ids', '')));
        $patterns = BellPattern::query()->with('periods')->get();
        $days = array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5]));

        $all = ScheduleEntry::query()->with(['subject', 'teacher', 'classroom'])->where('semester_id', $sem->id)->get();
        $sheets = [];

        if ($type === 'kelas') {
            $classes = Classroom::query()->where('academic_year_id', $sem->academic_year_id)
                ->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get();
            $homerooms = \DB::table('homeroom_assignments as h')->join('teachers as t', 't.id', '=', 'h.teacher_id')
                ->whereIn('h.classroom_id', $classes->pluck('id'))->get(['h.classroom_id', 't.name', 't.front_title', 't.back_title'])
                ->mapWithKeys(fn ($t) => [$t->classroom_id => trim(trim(($t->front_title ? $t->front_title.' ' : '').$t->name).($t->back_title ? ', '.$t->back_title : ''))]);

            foreach ($classes as $c) {
                $mine = $all->where('classroom_id', $c->id);
                $sheets[] = [
                    'title' => 'JADWAL PELAJARAN KELAS '.mb_strtoupper($c->name),
                    'meta' => isset($homerooms[$c->id]) ? 'Wali kelas: '.$homerooms[$c->id] : '',
                    'grid' => $this->grid($days, $patterns, $mine, fn (ScheduleEntry $e) => [$e->subject?->label() ?? '?', $e->teacher?->full_name ?? '']),
                ];
            }
        } else {
            $teachers = Teacher::query()->whereIn('id', $ids ?: $all->pluck('teacher_id')->unique()->all())->orderBy('name')->get();

            foreach ($teachers as $t) {
                $mine = $all->where('teacher_id', $t->id);
                if ($mine->isEmpty() && ! $ids) {
                    continue;
                }
                $sheets[] = [
                    'title' => 'JADWAL MENGAJAR '.mb_strtoupper($t->full_name),
                    'meta' => $mine->count().' jam pelajaran / minggu',
                    'grid' => $this->grid($days, $patterns, $mine, fn (ScheduleEntry $e) => [$e->classroom?->name ?? '?', $e->subject?->label() ?? '']),
                ];
            }
        }

        $setting = \App\Models\SchoolSetting::current();
        $logo = null;
        if ($setting?->logo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($setting->logo_path)) {
            $disk = \Illuminate\Support\Facades\Storage::disk('public');
            if ($disk->size($setting->logo_path) <= 1_048_576) {
                $logo = 'data:'.($disk->mimeType($setting->logo_path) ?: 'image/png').';base64,'.base64_encode($disk->get($setting->logo_path));
            }
        }

        return view('schedule.print', [
            'sheets' => $sheets,
            'semester' => $sem,
            'school' => mb_strtoupper((string) ($setting?->name ?: 'SEKOLAH')),
            'address' => collect([$setting?->address, $setting?->city])->filter()->implode(', '),
            'logo' => $logo,
            'dayLabels' => collect($days)->mapWithKeys(fn (int $d) => [$d => mb_strtoupper(BellPattern::DAYS[$d] ?? (string) $d)])->all(),
        ]);
    }

    /**
     * Susun grid baris × hari. Jam berturut-turut dengan isi sama digabung (rowspan); istirahat/ibadah tampil sebagai baris abu-abu.
     *
     * @param  Collection<int, BellPattern>  $patterns
     * @param  Collection<int, ScheduleEntry>  $entries
     * @return array{days: list<int>, rows: list<array<int, array<string, mixed>|null>>}
     */
    private function grid(array $days, Collection $patterns, Collection $entries, \Closure $text): array
    {
        $cols = [];
        $max = 0;

        foreach ($days as $iso) {
            $pattern = $patterns->first(fn (BellPattern $p): bool => in_array($iso, array_map('intval', $p->days ?? []), true));
            $periods = $pattern ? $pattern->periods->values() : collect();
            $by = $entries->where('day', $iso)->groupBy('bell_period_id');
            $cells = [];
            $i = 0;

            while ($i < $periods->count()) {
                $p = $periods[$i];
                $time = substr((string) $p->start_time, 0, 5).'–'.substr((string) $p->end_time, 0, 5);

                if ($p->is_break) {
                    $cells[] = ['type' => 'break', 'label' => mb_strtoupper($p->label), 'time' => $time, 'span' => 1];
                    $i++;

                    continue;
                }

                $grp = $by->get($p->id);
                $e = $grp?->first();
                $span = 1;
                $last = $time;
                $sig = fn ($g): string => $g->map(fn (ScheduleEntry $x): string => $x->subject_id.'|'.$x->teacher_id.'|'.$x->classroom_id)->sort()->implode(',');

                if ($e) {
                    $key = $sig($grp);
                    while (($n = $periods->get($i + $span)) && ! $n->is_break && ($f = $by->get($n->id)) && $sig($f) === $key) {
                        $last = substr((string) $n->end_time, 0, 5);
                        $span++;
                    }
                    $time = substr((string) $p->start_time, 0, 5).'–'.$last;
                    // dua kelas bersamaan (mis. PJOK digabung): tampil berdampingan "X AKL + X TJKT 1"
                    $texts = $grp->map(fn (ScheduleEntry $x): array => $text($x));
                    $main = $texts->pluck(0)->unique()->implode(' + ');
                    $sub = $texts->pluck(1)->unique()->filter()->implode(' / ');
                }

                $cells[] = ['type' => 'lesson', 'label' => $p->label, 'time' => $time, 'span' => $span, 'main' => $main ?? '', 'sub' => $sub ?? '', 'filled' => (bool) $e];
                unset($main, $sub);
                $i += $span;
            }

            $cols[$iso] = $cells;
            $max = max($max, $periods->count());
        }

        // Ratakan ke baris: tiap kolom punya "kursor" baris; sel yang tercakup rowspan dilewati.
        $rows = [];

        for ($r = 0; $r < $max; $r++) {
            $line = [];
            foreach ($days as $iso) {
                $line[$iso] = null;
            }
            $rows[$r] = $line;
        }

        foreach ($cols as $iso => $cells) {
            $r = 0;
            foreach ($cells as $cell) {
                $rows[$r][$iso] = $cell;
                for ($k = 1; $k < $cell['span']; $k++) {
                    $rows[$r + $k][$iso] = ['type' => 'covered'];
                }
                $r += $cell['span'];
            }
        }

        return ['days' => $days, 'rows' => $rows];
    }
}
