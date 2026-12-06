<?php

namespace App\Support;

use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Menyalin kalender akademik satu tahun ajaran ke tahun ajaran lain (tanggal digeser sejumlah tahun). */
class AcademicEventCopier
{
    /** @return array{created:int, skipped:int, conflicts:list<string>, review:int, outside:int, shift:int} */
    public function copy(AcademicYear $from, AcademicYear $to, bool $dryRun): array
    {
        $fs = Carbon::parse($from->start_date)->startOfDay();
        $fe = Carbon::parse($from->end_date)->endOfDay();
        $ts = Carbon::parse($to->start_date)->startOfDay();
        $te = Carbon::parse($to->end_date)->endOfDay();
        $shift = $ts->year - $fs->year;

        $events = AcademicEvent::query()->whereDate('start_date', '<=', $fe)->whereDate('end_date', '>=', $fs)->orderBy('start_date')->get();

        $created = $skipped = $review = $outside = 0;
        $conflicts = [];
        $batch = [];
        $rows = [];

        foreach ($events as $e) {
            $s = Carbon::parse($e->start_date)->addYearsNoOverflow($shift);
            $en = Carbon::parse($e->end_date)->addYearsNoOverflow($shift);

            if ($s->gt($te) || $en->lt($ts)) {
                $outside++;

                continue;
            }

            if (AcademicEvent::query()->where('title', $e->title)->whereDate('start_date', $s->toDateString())->exists()) {
                $skipped++;

                continue;
            }

            $c = AcademicEvent::conflict($s->toDateString(), $en->toDateString(), $e->type, (bool) $e->is_holiday);
            $mine = in_array($e->type, AcademicEvent::EXCLUSIVE, true);

            foreach ($batch as $b) {
                if ($b['s']->lte($en) && $b['e']->gte($s) && ($mine ? ($b['excl'] || $b['holiday']) : ($e->is_holiday && $b['excl']))) {
                    $c ??= (object) ['title' => $b['title']];
                }
            }

            if ($c) {
                $conflicts[] = "{$e->title} ({$s->format('d M Y')}) bertabrakan dengan \"{$c->title}\"";

                continue;
            }

            $batch[] = ['s' => $s, 'e' => $en, 'excl' => $mine, 'holiday' => (bool) $e->is_holiday, 'title' => $e->title];
            $rows[] = [
                'title' => $e->title, 'type' => $e->type, 'start_date' => $s->toDateString(), 'end_date' => $en->toDateString(),
                'is_holiday' => $e->is_holiday, 'description' => $e->description, 'created_at' => now(), 'updated_at' => now(),
            ];
            $created++;

            // Libur keagamaan/nasional sering berpindah tanggal tiap tahun: perlu dicek manual.
            if ($e->type === 'libur_nasional') {
                $review++;
            }
        }

        if (! $dryRun && $rows) {
            DB::transaction(function () use ($rows): void {
                foreach (array_chunk($rows, 100) as $chunk) {
                    AcademicEvent::query()->insert($chunk);
                }
            });
            \Illuminate\Support\Facades\Cache::forget('academic.holidays');
        }

        return ['created' => $created, 'skipped' => $skipped, 'conflicts' => $conflicts, 'review' => $review, 'outside' => $outside, 'shift' => $shift];
    }
}
