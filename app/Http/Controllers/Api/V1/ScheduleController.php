<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\BellPattern;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Jadwal pelajaran untuk GrisaKAD: guru (jadwal mengajar) dan siswa (jadwal kelasnya). */
class ScheduleController extends Controller
{
    /** GET /me/schedule */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && in_array($user->account_type, ['teacher', 'student'], true), 403);

        $sem = Semester::current();
        $isTeacher = $user->account_type === 'teacher';
        $today = now('Asia/Jakarta')->toDateString();

        $out = [
            'role' => $isTeacher ? 'teacher' : 'student', 'today' => $today, 'today_iso' => (int) now('Asia/Jakarta')->format('N'),
            'semester' => $sem ? ['name' => $sem->name, 'year' => $sem->academicYear?->name] : null,
            'class' => null, 'holiday' => null, 'events' => [], 'days' => [],
        ];

        $events = AcademicEvent::query()->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->get();
        $out['events'] = $events->map(fn (AcademicEvent $e) => ['title' => $e->title, 'type' => $e->type, 'holiday' => (bool) $e->is_holiday])->all();
        $out['holiday'] = optional($events->firstWhere('is_holiday', true))->title;

        if (! $sem) {
            return response()->json(['data' => $out]);
        }

        $q = ScheduleEntry::query()->with(['subject', 'teacher', 'classroom'])->where('semester_id', $sem->id);

        if ($isTeacher) {
            abort_unless($user->teacher_id, 403);
            $q->where('teacher_id', $user->teacher_id);
        } else {
            $year = AcademicYear::query()->where('is_active', true)->first();
            $classId = ($year && $user->student_id) ? DB::table('student_enrollments')->where('student_id', $user->student_id)->where('academic_year_id', $year->id)->value('classroom_id') : null;
            $out['class'] = $classId ? DB::table('classrooms')->where('id', $classId)->value('name') : null;
            $q->where('classroom_id', $classId ?: 0);
        }

        $entries = $q->get();
        $patterns = BellPattern::query()->with('periods')->get();

        foreach (array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5])) as $iso) {
            $pattern = $patterns->first(fn (BellPattern $p): bool => in_array($iso, array_map('intval', $p->days ?? []), true));
            $out['days'][] = ['iso' => $iso, 'label' => BellPattern::DAYS[$iso] ?? (string) $iso, 'items' => $pattern ? $this->items($pattern, $entries->where('day', $iso), $isTeacher) : []];
        }

        return response()->json(['data' => $out]);
    }

    /** Susun jam hari itu: jam berturut-turut dengan isi sama digabung; istirahat tampil sebagai baris tersendiri. */
    private function items(BellPattern $pattern, Collection $entries, bool $isTeacher): array
    {
        $by = $entries->groupBy('bell_period_id');
        $periods = $pattern->periods->values();
        $hm = fn ($t): string => substr((string) $t, 0, 5);
        $sig = fn ($g): string => $g->map(fn (ScheduleEntry $e): string => $e->subject_id.'|'.$e->teacher_id.'|'.$e->classroom_id)->sort()->implode(',');
        $out = [];
        $no = 0;
        $i = 0;

        while ($i < $periods->count()) {
            $p = $periods[$i];

            if ($p->is_break) {
                $out[] = ['type' => 'break', 'label' => $p->label, 'start' => $hm($p->start_time), 'end' => $hm($p->end_time)];
                $i++;

                continue;
            }

            $no++;
            $grp = $by->get($p->id);
            $span = 1;
            $last = $p->end_time;

            if ($grp) {
                $key = $sig($grp);
                while (($n = $periods->get($i + $span)) && ! $n->is_break && ($f = $by->get($n->id)) && $sig($f) === $key) {
                    $last = $n->end_time;
                    $span++;
                }
            }

            $out[] = [
                'type' => 'lesson', 'jam_from' => $no, 'jam_to' => $no + $span - 1, 'start' => $hm($p->start_time), 'end' => $hm($last),
                'subject' => $grp?->first()?->subject?->name, 'subject_short' => $grp?->first()?->subject?->label(),
                'classes' => $grp && $isTeacher ? $grp->map(fn (ScheduleEntry $e) => $e->classroom?->name)->filter()->values()->all() : [],
                'teacher' => $grp && ! $isTeacher ? $grp->first()->teacher?->full_name : null,
            ];

            $no += $span - 1;
            $i += $span;
        }

        return $out;
    }
}
