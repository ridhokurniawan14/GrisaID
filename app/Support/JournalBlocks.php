<?php

namespace App\Support;

use App\Models\BellPattern;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Pertemuan mengajar pada satu tanggal menurut jadwal: jam berturut-turut dengan guru, kelas & mapel sama digabung. */
final class JournalBlocks
{
    /**
     * @return Collection<int, array<string, mixed>> urut jam; tiap elemen memuat teacher_id, classroom_id, class, subject_id, subject, subject_short, jam_from, jam_to, start, end
     */
    public static function forDay(Semester $sem, Carbon $date, ?string $teacherId = null): Collection
    {
        $iso = (int) $date->format('N');
        $pattern = BellPattern::query()->with('periods')->get()->first(fn (BellPattern $p): bool => in_array($iso, array_map('intval', $p->days ?? []), true));

        if (! $pattern) {
            return collect();
        }

        $entries = ScheduleEntry::query()->with(['subject', 'classroom'])->where(['semester_id' => $sem->id, 'day' => $iso])
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))->get();

        $no = 0;
        $lessons = $pattern->periods->values()->reject(fn ($p) => $p->is_break)->map(function ($p) use (&$no): array {
            $no++;

            return ['id' => $p->id, 'no' => $no, 'start' => substr((string) $p->start_time, 0, 5), 'end' => substr((string) $p->end_time, 0, 5)];
        })->values();

        $out = collect();

        foreach ($entries->groupBy(fn (ScheduleEntry $e): string => $e->teacher_id.'|'.$e->classroom_id) as $rows) {
            $byPeriod = $rows->keyBy('bell_period_id');
            $cur = null;

            foreach ($lessons as $l) {
                $e = $byPeriod->get($l['id']);

                if ($e && $cur && $cur['subject_id'] === $e->subject_id && $cur['jam_to'] === $l['no'] - 1) {
                    $cur['jam_to'] = $l['no'];
                    $cur['end'] = $l['end'];

                    continue;
                }

                if ($cur) {
                    $out->push($cur);
                    $cur = null;
                }

                if ($e) {
                    $cur = ['teacher_id' => $e->teacher_id, 'classroom_id' => (int) $e->classroom_id, 'class' => $e->classroom?->name, 'subject_id' => $e->subject_id,
                        'subject' => $e->subject?->name, 'subject_short' => $e->subject?->label(), 'jam_from' => $l['no'], 'jam_to' => $l['no'], 'start' => $l['start'], 'end' => $l['end']];
                }
            }

            if ($cur) {
                $out->push($cur);
            }
        }

        return $out->sortBy('jam_from')->values();
    }
}
