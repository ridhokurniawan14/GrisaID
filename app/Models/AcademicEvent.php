<?php

namespace App\Models;

use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class AcademicEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'is_holiday' => 'boolean'];

    /** Jenis agenda. holiday = nilai awal "hari tidak efektif" saat jenis dipilih (bisa diubah per agenda). */
    public const TYPES = [
        'libur_nasional' => ['label' => 'Libur nasional', 'holiday' => true, 'color' => '#ef4444'],
        'libur_sekolah' => ['label' => 'Libur sekolah', 'holiday' => true, 'color' => '#f97316'],
        'ujian' => ['label' => 'Ujian / penilaian', 'holiday' => false, 'color' => '#8b5cf6'],
        'kegiatan' => ['label' => 'Kegiatan sekolah', 'holiday' => false, 'color' => '#0ea5e9'],
        'rapor' => ['label' => 'Pembagian rapor', 'holiday' => false, 'color' => '#10b981'],
        'lainnya' => ['label' => 'Lainnya', 'holiday' => false, 'color' => '#6b7280'],
    ];

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('academic.holidays');
        static::saved($forget);
        static::deleted($forget);
    }

    /** Himpunan tanggal "Y-m-d" hari tidak efektif (disimpan 10 menit; terhapus otomatis saat agenda berubah). @return array<string, true> */
    public static function holidayDates(): array
    {
        return Cache::remember('academic.holidays', 600, function (): array {
            $set = [];

            foreach (static::query()->where('is_holiday', true)->get(['start_date', 'end_date']) as $e) {
                $end = $e->end_date->lt($e->start_date) ? $e->start_date : $e->end_date->copy()->min($e->start_date->copy()->addDays(120));

                foreach (CarbonPeriod::create($e->start_date, $end) as $d) {
                    $set[$d->toDateString()] = true;
                }
            }

            return $set;
        });
    }

    public static function isHoliday(string $date): bool
    {
        return isset(static::holidayDates()[$date]);
    }

    /** Jenis yang tidak boleh bertumpuk dengan agenda penting lain pada tanggal yang sama. */
    public const EXCLUSIVE = ['ujian', 'rapor'];

    /**
     * Agenda lain yang bertabrakan: ujian/rapor tidak boleh tumpang tindih dengan ujian/rapor lain maupun hari libur.
     * Kegiatan/lainnya boleh berdampingan dengan apa pun (mis. upacara pada hari libur nasional); libur dengan libur dianggap satu blok.
     */
    public static function conflict(string $start, string $end, string $type, bool $holiday, ?int $ignoreId = null): ?self
    {
        $mine = in_array($type, self::EXCLUSIVE, true);
        if (! $mine && ! $holiday) {
            return null;
        }

        return static::query()->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(fn ($q) => $mine
                ? $q->whereIn('type', self::EXCLUSIVE)->orWhere('is_holiday', true)
                : $q->whereIn('type', self::EXCLUSIVE))
            ->orderBy('start_date')->first();
    }

    public function typeInfo(): array
    {
        return self::TYPES[$this->type] ?? self::TYPES['lainnya'];
    }
}
