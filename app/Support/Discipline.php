<?php

namespace App\Support;

use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Hitungan poin kesiswaan: kumulatif sampai lulus; pelanggaran menambah, prestasi mengurangi (minimum 0). */
final class Discipline
{
    /** Ekspresi SQL poin bertanda untuk discipline_records. */
    public const SIGNED = "case when kind = 'pelanggaran' then points else -points end";

    /** @var Collection<int, object>|null */
    private static ?Collection $levels = null;

    /** @return Collection<int, object> tingkat urut dari batas terendah */
    public static function levels(): Collection
    {
        return self::$levels ??= DB::table('discipline_levels')->where('min_points', '>', 0)->orderBy('min_points')->get();
    }

    /** Subquery total poin per siswa (hanya catatan yang tidak dibatalkan). */
    public static function totalsQuery()
    {
        return DB::table('discipline_records')->whereNull('voided_at')->selectRaw('student_id, sum('.self::SIGNED.') as pts')->groupBy('student_id');
    }

    /** @param  Collection<int, int|string>  $ids  @return array<int|string, int> */
    public static function totals(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        return self::totalsQuery()->whereIn('student_id', $ids)->pluck('pts', 'student_id')->map(fn ($v): int => max(0, (int) $v))->all();
    }

    /** Tingkat tertinggi yang batas poinnya sudah tercapai (null bila belum ada). */
    public static function levelFor(int $points): ?object
    {
        return self::levels()->last(fn ($l): bool => $points >= $l->min_points);
    }

    /**
     * Status tiap siswa: total, tingkat tercapai, dan apakah perlu diterbitkan surat.
     *
     * @param  Collection<int, int|string>  $ids
     * @return array<int|string, array{total:int, level:?string, level_id:?int, needs_letter:bool, letters:int}>
     */
    public static function status(Collection $ids): array
    {
        $totals = self::totals($ids);
        $cover = $ids->isEmpty() ? collect() : DB::table('discipline_letters')->whereIn('student_id', $ids)->selectRaw('student_id, max(level_min) as m, count(*) as n')->groupBy('student_id')->get()->keyBy('student_id');
        $out = [];

        foreach ($ids as $id) {
            $pts = $totals[$id] ?? 0;
            $lv = self::levelFor($pts);
            $c = $cover[$id] ?? null;
            $out[$id] = [
                'total' => $pts,
                'level' => $lv?->name,
                'level_id' => $lv?->id,
                'needs_letter' => $lv !== null && (int) ($c->m ?? -1) < $lv->min_points,
                'letters' => (int) ($c->n ?? 0),
            ];
        }

        return $out;
    }

    /** @param  Collection<int, int|string>  $ids  @return Collection<int|string, string> student_id => nama kelas */
    public static function classes(Collection $ids): Collection
    {
        $year = AcademicYear::query()->where('is_active', true)->first();

        return $year && $ids->isNotEmpty()
            ? DB::table('student_enrollments as e')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')->where('e.academic_year_id', $year->id)->whereIn('e.student_id', $ids)->pluck('c.name', 'e.student_id')
            : collect();
    }

    /** Siswa aktif yang sudah mencapai batas tapi suratnya belum terbit. @return list<array<string, mixed>> */
    public static function suggest(int $limit = 100): array
    {
        $low = self::levels()->first();
        if (! $low) {
            return [];
        }

        $rows = DB::table('students as s')->joinSub(self::totalsQuery(), 't', 't.student_id', '=', 's.id')
            ->where('s.status', StudentStatus::Active->value)->where('t.pts', '>=', $low->min_points)->orderByDesc('t.pts')->limit(500)->get(['s.id', 's.uuid', 's.full_name', 't.pts']);
        $st = self::status($rows->pluck('id'));
        $cls = self::classes($rows->pluck('id'));

        return $rows->filter(fn ($r): bool => $st[$r->id]['needs_letter'])->take($limit)->map(fn ($r): array => [
            'uuid' => $r->uuid, 'name' => $r->full_name, 'class' => $cls[$r->id] ?? null, 'total' => $st[$r->id]['total'], 'level' => $st[$r->id]['level'], 'needs_letter' => true,
        ])->values()->all();
    }
}
