<?php

namespace App\Models;

use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Semester extends Model
{
    protected $guarded = [];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        // Hanya satu semester aktif di seluruh sekolah.
        static::saved(function (Semester $s): void {
            if ($s->is_active) {
                static::query()->whereKeyNot($s->id)->where('is_active', true)->update(['is_active' => false]);
            }
        });
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public static function current(): ?self
    {
        return static::query()->where('is_active', true)->first();
    }

    /** Hari efektif = hari sekolah (config grisa.school_days) dalam rentang semester, di luar hari libur kalender akademik. */
    public function effectiveDays(): int
    {
        $school = array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5]));
        $holidays = AcademicEvent::holidayDates();
        $n = 0;

        foreach (CarbonPeriod::create($this->start_date, $this->end_date) as $d) {
            if (in_array($d->dayOfWeekIso, $school, true) && ! isset($holidays[$d->toDateString()])) {
                $n++;
            }
        }

        return $n;
    }

    /** Jumlah hari sekolah yang sudah berlalu s.d. hari ini (termasuk hari ini) dari hari efektif. */
    public function effectiveDaysElapsed(): int
    {
        $school = array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5]));
        $holidays = AcademicEvent::holidayDates();
        $end = now()->startOfDay()->min($this->end_date);

        if ($end->lt($this->start_date)) {
            return 0;
        }

        $n = 0;
        foreach (CarbonPeriod::create($this->start_date, $end) as $d) {
            if (in_array($d->dayOfWeekIso, $school, true) && ! isset($holidays[$d->toDateString()])) {
                $n++;
            }
        }

        return $n;
    }
}
