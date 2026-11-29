<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentGuardian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * GET /api/v1/me/profile (scope me:read) — biodata siswa yang sedang masuk. HANYA-BACA dan hanya miliknya sendiri
 * (id siswa diambil dari token, bukan dari parameter). Tidak memuat NIK/KK.
 */
class ProfileController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('api');
        $student = $user?->student_id ? Student::query()->find($user->student_id) : null;

        abort_if($student === null, 404, 'Akun ini bukan akun siswa.');

        $year = AcademicYear::query()->where('is_active', true)->first();
        $class = $major = $classId = $homeroom = null;

        if ($year) {
            try {
                $row = DB::table('student_enrollments as e')
                    ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                    ->leftJoin('majors as m', 'm.id', '=', 'c.major_id')
                    ->where('e.student_id', $student->id)->where('e.academic_year_id', $year->id)
                    ->first(['c.id as class_id', 'c.name as class', 'm.name as major']);
                $classId = $row->class_id ?? null;
                $class = $row->class ?? null;
                $major = $row->major ?? null;
            } catch (Throwable) {
                $class = DB::table('student_enrollments as e')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                    ->where('e.student_id', $student->id)->where('e.academic_year_id', $year->id)->value('c.name');
            }
        }

        // Wali kelas dari kelas siswa pada tahun ajaran aktif.
        try {
            if ($classId && ($h = DB::table('homeroom_assignments')->where('classroom_id', $classId)->first())) {
                $homeroom = \App\Models\Teacher::query()->find($h->teacher_id)?->full_name;
            }
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $order = ['ayah', 'ibu', 'wali'];
            $rel = fn($g): string => $g->relation instanceof \BackedEnum ? (string) $g->relation->value : (string) $g->relation;
            $guardians = StudentGuardian::query()->where('student_id', $student->id)->get()
                ->sortBy(fn($g) => ($i = array_search($rel($g), $order, true)) === false ? 9 : $i)
                ->map(fn($g): array => [
                    'relation' => $rel($g),
                    'name' => $g->name,
                    'occupation' => $g->occupation,
                    'whatsapp' => $g->whatsapp,
                ])->values()->all();
        } catch (Throwable $e) {
            report($e);
            $guardians = [];
        }

        return response()
            ->json(['data' => [
                'uuid' => $student->uuid,
                'full_name' => $student->full_name,
                'nisn' => $student->nisn,
                'nis' => $student->nis,
                'gender' => $this->plain($student->gender),
                'birth_place' => $student->birth_place,
                'birth_date' => $student->birth_date ? (is_string($student->birth_date) ? substr($student->birth_date, 0, 10) : $student->birth_date->format('Y-m-d')) : null,
                'address' => $student->address,
                'phone' => $student->phone,
                'entry_year' => $student->entry_year ? (int) $student->entry_year : null,
                'status' => $this->plain($student->status),
                'class' => $class,
                'major' => $major,
                'academic_year' => $year?->name,
                'homeroom' => $homeroom,
                'guardians' => $guardians,
            ]])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Enum berbacking → nilainya; selain itu apa adanya. */
    private function plain(mixed $v): ?string
    {
        return $v instanceof \BackedEnum ? (string) $v->value : ($v === null ? null : (string) $v);
    }
}
