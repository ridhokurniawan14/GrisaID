<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\StudentGuardian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kontak WhatsApp siswa-siswa di kelas yang diwalikan guru yang sedang masuk.
 * Prioritas: kontak utama wali, lalu ayah → ibu → wali, terakhir nomor siswa sendiri.
 * Hanya wali kelas pada tahun ajaran aktif; nomor tidak dikirim ke siapa pun selain wali kelasnya.
 */
class ContactsController extends Controller
{
    public static function normalize(?string $raw): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if ($d === '' || $d === null) {
            return null;
        }
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        } elseif (str_starts_with($d, '8')) {
            $d = '62' . $d;
        }

        return (str_starts_with($d, '62') && strlen($d) >= 10 && strlen($d) <= 15) ? $d : null;
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $year) {
            return response()->json(['data' => (object) []]);
        }

        $classIds = DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $user->teacher_id)->where('c.academic_year_id', $year->id)->pluck('c.id');

        $students = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->whereIn('e.classroom_id', $classIds)->where('e.academic_year_id', $year->id)->whereNull('s.deleted_at')
            ->get(['s.id', 's.uuid', 's.nisn', 's.phone']);

        $guardians = StudentGuardian::query()->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        $order = ['ayah' => 0, 'ibu' => 1, 'wali' => 2];
        $rel = fn($g): string => $g->relation instanceof \BackedEnum ? (string) $g->relation->value : (string) $g->relation;

        $out = [];
        foreach ($students as $s) {
            $best = ($guardians[$s->id] ?? collect())
                ->filter(fn($g) => self::normalize($g->whatsapp) !== null)
                ->sortBy(fn($g) => ($g->is_primary_contact ? 0 : 10) + ($order[$rel($g)] ?? 9))
                ->first();

            if ($best) {
                $out[$s->uuid] = ['phone' => self::normalize($best->whatsapp), 'source' => $rel($best), 'name' => $best->name, 'nisn' => $s->nisn];
            } elseif (($p = self::normalize($s->phone)) !== null) {
                $out[$s->uuid] = ['phone' => $p, 'source' => 'siswa', 'name' => null, 'nisn' => $s->nisn];
            }
        }

        return response()->json(['data' => (object) $out])->header('Cache-Control', 'no-store, private');
    }

    /** Daftar siswa kelas yang diwalikan (data siswa + kontak WA terbaik). */
    public function roster(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $year) {
            return response()->json(['data' => []]);
        }

        $classes = DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $user->teacher_id)->where('c.academic_year_id', $year->id)
            ->orderBy('c.name')->get(['c.id', 'c.name']);

        $rows = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->whereIn('e.classroom_id', $classes->pluck('id'))->where('e.academic_year_id', $year->id)->whereNull('s.deleted_at')
            ->orderBy('s.full_name')->get(['e.classroom_id', 's.id', 's.uuid', 's.full_name', 's.nisn', 's.nis', 's.gender', 's.phone', 's.birth_place', 's.birth_date', 's.address', 's.entry_year']);

        $guardians = StudentGuardian::query()->whereIn('student_id', $rows->pluck('id'))->get()->groupBy('student_id');
        $order = ['ayah' => 0, 'ibu' => 1, 'wali' => 2];
        $rel = fn($g): string => $g->relation instanceof \BackedEnum ? (string) $g->relation->value : (string) $g->relation;

        $data = $classes->map(function ($c) use ($rows, $guardians, $order, $rel) {
            $students = $rows->where('classroom_id', $c->id)->map(function ($s) use ($guardians, $order, $rel) {
                $best = ($guardians[$s->id] ?? collect())
                    ->filter(fn($g) => self::normalize($g->whatsapp) !== null)
                    ->sortBy(fn($g) => ($g->is_primary_contact ? 0 : 10) + ($order[$rel($g)] ?? 9))
                    ->first();
                $contact = $best
                    ? ['phone' => self::normalize($best->whatsapp), 'source' => $rel($best), 'name' => $best->name]
                    : (($p = self::normalize($s->phone)) !== null ? ['phone' => $p, 'source' => 'siswa', 'name' => null] : null);

                return [
                    'id' => $s->uuid,
                    'name' => $s->full_name,
                    'nisn' => $s->nisn,
                    'nis' => $s->nis,
                    'gender' => $s->gender instanceof \BackedEnum ? $s->gender->value : $s->gender,
                    'birth_place' => $s->birth_place,
                    'birth_date' => $s->birth_date ? substr((string) $s->birth_date, 0, 10) : null,
                    'address' => $s->address,
                    'entry_year' => $s->entry_year,
                    'phone' => self::normalize($s->phone),
                    'guardians' => ($guardians[$s->id] ?? collect())
                        ->sortBy(fn($g) => $order[$rel($g)] ?? 9)
                        ->map(fn($g) => ['relation' => $rel($g), 'name' => $g->name, 'occupation' => $g->occupation, 'phone' => self::normalize($g->whatsapp), 'primary' => (bool) $g->is_primary_contact])
                        ->values(),
                    'contact' => $contact,
                ];
            })->values();

            return ['class' => ['id' => $c->id, 'name' => $c->name], 'students' => $students];
        })->values();

        return response()->json(['data' => $data])->header('Cache-Control', 'no-store, private');
    }
}
