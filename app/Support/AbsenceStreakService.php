<?php

namespace App\Support;

use App\Models\AcademicYear;
use Illuminate\Support\Facades\DB;

/**
 * Mendeteksi siswa alpa berturut-turut. Alpa = hari sekolah tanpa catatan, atau tercatat "alpa".
 * Hari sekolah = tanggal hari sekolah (config grisa.school_days, di luar hari libur kalender akademik) yang punya minimal satu siswa hadir/terlambat.
 * Sakit/izin/hadir/terlambat memutus rangkaian. Satu rangkaian menghasilkan satu peringatan (unik siswa + hari pertama), yang diperbarui bila berlanjut.
 */
final class AbsenceStreakService
{
    private const LOOKBACK_DAYS = 45;

    public static function threshold(): int
    {
        return max(2, (int) config('grisa.absence_alert_days', 3));
    }

    /** @return int jumlah peringatan baru */
    public static function run(): int
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $year) {
            return 0;
        }

        $today = now()->toDateString();
        $skipToday = now()->hour < 14; // sebelum jam 14 hari ini belum dianggap selesai

        $days = DB::table('gate_attendances')->whereIn('status', ['hadir', 'terlambat'])
            ->whereBetween('date', [now()->subDays(self::LOOKBACK_DAYS)->toDateString(), $today])
            ->distinct()->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))
            ->filter(fn ($d) => GateReportService::isSchoolDay($d) && ! ($skipToday && $d === $today))
            ->sortDesc()->values();

        DB::table('absence_alerts')->where('ongoing', true)->update(['ongoing' => false]); // yang masih berlanjut dinyalakan lagi di bawah

        $need = self::threshold();
        if ($days->count() < $need) {
            return 0;
        }

        $records = [];
        DB::table('gate_attendances')->whereIn('date', $days->all())->get(['student_id', 'date', 'status'])
            ->each(function ($r) use (&$records): void {
                $records[$r->student_id][substr((string) $r->date, 0, 10)] = $r->status;
            });

        $new = 0;

        DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.academic_year_id', $year->id)->whereNull('s.deleted_at')
            ->orderBy('e.id')->select('e.student_id', 'e.classroom_id')
            ->each(function ($e) use ($days, $records, $need, &$new): void {
                $alpa = [];

                foreach ($days as $d) {
                    $st = $records[$e->student_id][$d] ?? null;
                    if ($st !== null && $st !== 'alpa') {
                        break;
                    }
                    $alpa[] = $d;
                }

                if (count($alpa) < $need) {
                    return;
                }

                $from = end($alpa);
                $row = DB::table('absence_alerts')->where('student_id', $e->student_id)->where('from_date', $from);
                $values = ['classroom_id' => $e->classroom_id, 'to_date' => $alpa[0], 'streak_days' => count($alpa), 'ongoing' => true, 'updated_at' => now()];

                if ($row->exists()) {
                    $row->update($values);
                } else {
                    DB::table('absence_alerts')->insert($values + ['student_id' => $e->student_id, 'from_date' => $from, 'created_at' => now()]);
                    $new++;
                }
            });

        return $new;
    }
}
