<?php

namespace App\Support;

use App\Models\AcademicEvent;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\TeachingJournal;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/** Membandingkan pertemuan menurut jadwal dengan jurnal yang sudah diisi guru. */
final class JournalMonitor
{
    /**
     * @return array{rows: list<array<string, mixed>>, total: int, filled: int, days: int}
     */
    public static function build(Semester $sem, string $from, string $to): array
    {
        $today = now('Asia/Jakarta');
        $start = Carbon::parse($from, 'Asia/Jakarta')->startOfDay();
        $end = Carbon::parse($to, 'Asia/Jakarta')->startOfDay()->min($today->copy()->startOfDay());
        $start = $start->max(Carbon::parse($sem->start_date)->startOfDay());

        if ($end->lt($start)) {
            return ['rows' => [], 'total' => 0, 'filled' => 0, 'days' => 0];
        }

        $schoolDays = array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5]));
        $holidays = AcademicEvent::holidayDates();
        $journals = TeachingJournal::query()->where('semester_id', $sem->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()
            ->mapWithKeys(fn (TeachingJournal $j): array => [$j->date->toDateString().'|'.$j->teacher_id.'|'.$j->classroom_id.'|'.$j->jam_from => true]);

        $per = [];
        $days = 0;
        $nowHm = $today->format('H:i');

        foreach (CarbonPeriod::create($start, $end) as $d) {
            if (! in_array((int) $d->format('N'), $schoolDays, true) || isset($holidays[$d->toDateString()])) {
                continue;
            }
            $days++;
            $isToday = $d->toDateString() === $today->toDateString();

            foreach (JournalBlocks::forDay($sem, $d) as $b) {
                if ($isToday && $b['end'] > $nowHm) {
                    continue; // pertemuan hari ini yang belum selesai belum dihitung
                }

                $t = $b['teacher_id'];
                $per[$t]['expected'] = ($per[$t]['expected'] ?? 0) + 1;
                $ok = isset($journals[$d->toDateString().'|'.$t.'|'.$b['classroom_id'].'|'.$b['jam_from']]);

                if ($ok) {
                    $per[$t]['filled'] = ($per[$t]['filled'] ?? 0) + 1;
                } else {
                    $per[$t]['missing'][] = ['date' => $d->toDateString(), 'class' => $b['class'], 'subject' => $b['subject_short'], 'jam' => $b['jam_from'] === $b['jam_to'] ? (string) $b['jam_from'] : $b['jam_from'].'–'.$b['jam_to']];
                }
            }
        }

        $names = Teacher::query()->whereIn('id', array_keys($per))->get()->keyBy('id');
        $rows = [];

        foreach ($per as $tid => $p) {
            $exp = $p['expected'] ?? 0;
            $fil = $p['filled'] ?? 0;
            $rows[] = ['teacher' => $names[$tid]?->full_name ?? '?', 'expected' => $exp, 'filled' => $fil, 'missing' => count($p['missing'] ?? []),
                'pct' => $exp ? (int) round($fil / $exp * 100) : 100, 'list' => $p['missing'] ?? []];
        }

        usort($rows, fn (array $a, array $b): int => [$b['missing'], $a['teacher']] <=> [$a['missing'], $b['teacher']]);

        return ['rows' => $rows, 'total' => array_sum(array_column($rows, 'expected')), 'filled' => array_sum(array_column($rows, 'filled')), 'days' => $days];
    }
}
