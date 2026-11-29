<?php

namespace App\Support;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Angka ringkas untuk dasbor GrisaID. Disimpan 60 detik supaya dasbor tetap ringan. Tiap angka aman bila kueri gagal. */
final class SchoolMetrics
{
    /** @return array<string, mixed> */
    public static function get(): array
    {
        return Cache::remember('school-metrics.v1', 60, fn (): array => self::compute());
    }

    /** @return array<string, mixed> */
    private static function compute(): array
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        $active = StudentStatus::Active->value;
        $enrolled = EnrollmentStatus::Active->value;

        $base = fn () => DB::table('student_enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
            ->where('e.academic_year_id', $year?->id ?? 0)
            ->where('e.status', $enrolled)
            ->whereNull('s.deleted_at');

        $students = fn () => DB::table('students')->where('status', $active)->whereNull('deleted_at');

        $byMajor = self::safe(fn () => $base()->leftJoin('majors as m', 'm.id', '=', 'c.major_id')
            ->selectRaw('m.code as major, c.grade as grade, count(*) as n')->groupBy('m.code', 'c.grade')->get()
            ->map(fn ($r) => ['major' => (string) ($r->major ?? '-'), 'grade' => (int) $r->grade, 'n' => (int) $r->n])->all(), []);

        return [
            'year' => $year?->name,
            'students' => self::safe(fn () => (int) $base()->count(), 0),
            'by_grade' => self::safe(fn () => $base()->selectRaw('c.grade as grade, count(*) as n')->groupBy('c.grade')->orderBy('c.grade')->pluck('n', 'grade')->map(fn ($n) => (int) $n)->all(), []),
            'by_major' => $byMajor,
            'gender' => self::safe(fn () => $base()->selectRaw('s.gender as gender, count(*) as n')->groupBy('s.gender')->pluck('n', 'gender')->map(fn ($n) => (int) $n)->all(), []),
            'classes' => self::safe(fn () => (int) DB::table('classrooms')->where('academic_year_id', $year?->id ?? 0)->count(), 0),
            'homerooms' => self::safe(fn () => (int) DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')->where('c.academic_year_id', $year?->id ?? 0)->count(), 0),
            'teachers' => self::safe(fn () => (int) DB::table('teachers')->where('status', 'aktif')->count(), 0),

            'active_students' => self::safe(fn () => (int) $students()->count(), 0),
            'student_accounts' => self::safe(fn () => (int) DB::table('users as u')->join('students as s', 's.id', '=', 'u.student_id')->where('u.account_type', 'student')->where('s.status', $active)->whereNull('s.deleted_at')->count(), 0),
            'teacher_accounts' => self::safe(fn () => (int) DB::table('users')->where('account_type', 'teacher')->count(), 0),
            'must_change' => self::safe(fn () => (int) DB::table('users')->whereIn('account_type', ['student', 'teacher'])->where('must_change_password', true)->count(), 0),

            'no_nisn' => self::safe(fn () => (int) $students()->where(fn ($q) => $q->whereNull('nisn')->orWhere('nisn', ''))->count(), null),
            'no_birth' => self::safe(fn () => (int) $students()->whereNull('birth_date')->count(), null),
            'no_guardian' => self::safe(fn () => (int) $students()->whereNotExists(fn ($q) => $q->from('student_guardians as g')->whereColumn('g.student_id', 'students.id')->whereNotNull('g.name')->where('g.name', '!=', ''))->count(), null),
            'no_class' => self::safe(fn () => $year ? (int) $students()->whereNotExists(fn ($q) => $q->from('student_enrollments as e2')->whereColumn('e2.student_id', 'students.id')->where('e2.academic_year_id', $year->id))->count() : null, null),
        ];
    }

    private static function safe(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            report($e);

            return $default;
        }
    }
}
