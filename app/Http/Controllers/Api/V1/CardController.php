<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentCardTemplate;
use App\Models\StudentPhoto;
use App\Support\StudentPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Kartu pelajar digital milik siswa yang sedang masuk. Hanya bila foto profil sudah disetujui. */
class CardController extends Controller
{
    private function student(Request $request): Student
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 404);

        return Student::findOrFail($user->student_id);
    }

    public function show(Request $request): JsonResponse
    {
        $s = $this->student($request);
        $hasPhoto = StudentPhoto::where('student_id', $s->id)->where('status', 'approved')->exists();

        $class = $major = null;
        try {
            $year = AcademicYear::query()->where('is_active', true)->first();
            if ($year) {
                $row = DB::table('student_enrollments as e')
                    ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                    ->leftJoin('majors as m', 'm.id', '=', 'c.major_id')
                    ->where('e.student_id', $s->id)->where('e.academic_year_id', $year->id)
                    ->first(['c.name as class', 'm.name as major']);
                $class = $row->class ?? null;
                $major = $row->major ?? null;
            }
        } catch (Throwable $e) {
            report($e);
        }

        $tpl = StudentCardTemplate::forEntryYear($s->entry_year ? (int) $s->entry_year : null);
        $school = SchoolSetting::current();

        return response()->json(['data' => [
            'eligible' => $hasPhoto,
            'reason' => $hasPhoto ? null : 'no_photo',
            'student' => [
                'full_name' => $s->full_name,
                'nisn' => $s->nisn,
                'nis' => $s->nis,
                'birth_place' => $s->birth_place,
                'birth_date' => $s->birth_date?->format('Y-m-d'),
                'class' => $class,
                'major' => $major,
                'entry_year' => $s->entry_year,
            ],
            'school' => [
                'name' => $school->name,
                'short_name' => $school->short_name,
                'address' => collect([$school->address, $school->city])->filter()->implode(', '),
                'phone' => $school->phone,
            ],
            // Masa berlaku: akhir tahun ajaran kelulusan (SMK 3 tahun) atau sampai menjadi alumni.
            'valid_until' => $s->entry_year ? sprintf('%d-06-30', ((int) $s->entry_year) + 3) : null,
            'template' => [
                'front' => (bool) ($tpl?->front_path && Storage::disk('local')->exists($tpl->front_path)),
                'back' => (bool) ($tpl?->back_path && Storage::disk('local')->exists($tpl->back_path)),
                'text_color' => $tpl?->text_color ?: '#111827',
                'version' => $tpl?->updated_at?->timestamp,
            ],
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function template(Request $request, string $side): StreamedResponse
    {
        abort_unless(in_array($side, ['front', 'back'], true), 404);
        $s = $this->student($request);
        abort_unless(StudentPhoto::where('student_id', $s->id)->where('status', 'approved')->exists(), 404);

        $tpl = StudentCardTemplate::forEntryYear($s->entry_year ? (int) $s->entry_year : null);
        $path = $tpl?->{$side . '_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=300']);
    }
}
