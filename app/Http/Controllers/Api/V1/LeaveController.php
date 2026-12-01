<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GateAttendance;
use App\Models\StudentLeave;
use App\Models\Teacher;
use App\Support\GateReportService;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sakit/izin per rentang tanggal, diinput wali kelas berdasarkan surat dari wali murid.
 * Tiap hari sekolah dalam rentang dicatat sebagai baris gate_attendances (method "wali", leave_id terisi), sehingga rekap,
 * dasbor dan laporan yang sudah ada otomatis ikut. Pemindaian gerbang pada hari itu tetap menggantikan tanda sakit/izin.
 */
class LeaveController extends Controller
{
    private const MAX_DAYS = 31;

    private function teacher(Request $request): Teacher
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        return Teacher::query()->findOrFail($user->teacher_id);
    }

    /** Kelas yang diwalikan guru ini (UUID kelas), pada tahun ajaran aktif. */
    private function myClassIds(Request $request): array
    {
        $t = $this->teacher($request);
        $year = AcademicYear::query()->where('is_active', true)->first();

        return $year ? DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $t->id)->where('c.academic_year_id', $year->id)->pluck('c.id')->all() : [];
    }

    /** Siswa (baris DB) bila ia murid kelas yang diwalikan guru ini; selain itu 403. */
    private function myStudent(Request $request, string $uuid): object
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        abort_unless($year && Str::isUuid($uuid), 403);

        $student = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.academic_year_id', $year->id)->whereIn('e.classroom_id', $this->myClassIds($request))
            ->where('s.uuid', $uuid)->whereNull('s.deleted_at')->first(['s.id', 's.uuid', 's.full_name']);
        abort_unless($student, 403, 'Siswa bukan di kelas yang Anda walikan.');

        return $student;
    }

    /** GET /me/leaves?class={uuid kelas} — daftar sakit/izin siswa kelas ini (terbaru dulu, maks. 60). */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['class' => ['required', 'uuid']]);
        $year = AcademicYear::query()->where('is_active', true)->first();
        $classId = $year ? DB::table('classrooms')->where('uuid', $request->query('class'))->where('academic_year_id', $year->id)->value('id') : null;
        abort_unless($classId && in_array($classId, $this->myClassIds($request)), 403, 'Kelas ini bukan kelas yang Anda walikan.');

        $today = now()->toDateString();
        $rows = StudentLeave::query()
            ->join('students as s', 's.id', '=', 'student_leaves.student_id')
            ->join('student_enrollments as e', function ($j) use ($year, $classId) {
                $j->on('e.student_id', '=', 's.id')->where('e.academic_year_id', $year->id)->where('e.classroom_id', $classId);
            })
            ->orderByDesc('student_leaves.from_date')->orderByDesc('student_leaves.id')->limit(60)
            ->get(['student_leaves.*', 's.uuid as s_uuid', 's.full_name as s_name']);

        return response()->json(['data' => $rows->map(function ($l) use ($today) {
            $from = substr((string) $l->from_date, 0, 10);
            $to = substr((string) $l->to_date, 0, 10);

            return [
                'id' => $l->id, 'type' => $l->type, 'from' => $from, 'to' => $to, 'note' => $l->note,
                'has_letter' => $l->letter_path !== null,
                'phase' => $to < $today ? 'selesai' : ($from > $today ? 'akan_datang' : 'berlangsung'),
                'student' => ['id' => $l->s_uuid, 'name' => $l->s_name],
            ];
        })->values()])->header('Cache-Control', 'no-store, private');
    }

    /** POST /me/leaves (multipart) — student, type, from, to, note?, letter? */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student' => ['required', 'uuid'],
            'type' => ['required', 'in:sakit,izin'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'note' => ['nullable', 'string', 'max:500'],
            'letter' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ], [
            'to.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'letter.mimes' => 'Surat harus berupa foto (JPG/PNG/WEBP) atau PDF.',
            'letter.max' => 'Ukuran surat maksimal 4 MB.',
        ]);

        $student = $this->myStudent($request, $data['student']);
        $from = \Carbon\Carbon::parse($data['from'])->startOfDay();
        $to = \Carbon\Carbon::parse($data['to'])->startOfDay();

        abort_if($from->lt(now()->subDays(60)->startOfDay()), 422, 'Tanggal mulai maksimal 60 hari ke belakang.');
        abort_if($to->gt(now()->addDays(60)->startOfDay()), 422, 'Tanggal selesai maksimal 60 hari ke depan.');
        abort_if($from->diffInDays($to) + 1 > self::MAX_DAYS, 422, 'Rentang maksimal '.self::MAX_DAYS.' hari. Pecah menjadi beberapa surat.');

        $days = collect(CarbonPeriod::create($from, $to))->map(fn ($d) => $d->toDateString())
            ->filter(fn ($d) => GateReportService::isSchoolDay($d))->values();
        abort_if($days->isEmpty(), 422, 'Tidak ada hari sekolah pada rentang tanggal ini.');

        $user = $request->user('api');
        $path = $request->file('letter')?->store('leaves', 'local');

        $applied = 0;
        $skipped = [];

        $leave = DB::transaction(function () use ($data, $student, $from, $to, $days, $user, $path, &$applied, &$skipped) {
            $leave = StudentLeave::query()->create([
                'student_id' => $student->id, 'type' => $data['type'], 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'letter_path' => $path, 'created_by' => $user->id,
            ]);

            foreach ($days as $d) {
                $row = GateAttendance::query()->where('student_id', $student->id)->whereDate('date', $d)->first();

                if ($row && in_array($row->status, ['hadir', 'terlambat'], true)) {
                    $skipped[] = $d; // sudah dipindai hadir: tidak diubah

                    continue;
                }

                $values = ['status' => $data['type'], 'method' => 'wali', 'scanned_by' => $user->id, 'leave_id' => $leave->id];

                if ($row) {
                    $row->update($values);
                } else {
                    GateAttendance::query()->create($values + ['student_id' => $student->id, 'date' => $d, 'scanned_at' => \Carbon\Carbon::parse($d)->startOfDay()]);
                }

                $applied++;
            }

            return $leave;
        });

        try {
            activity('wali-kelas')->causedBy($user)->withProperties(['siswa' => $student->full_name, 'jenis' => $data['type'], 'dari' => $from->toDateString(), 'sampai' => $to->toDateString(), 'hari' => $applied])
                ->log("Wali kelas mencatat {$data['type']} {$student->full_name}");
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'id' => $leave->id, 'applied' => $applied, 'skipped' => $skipped])->setStatusCode(201);
    }

    /** DELETE /me/leaves/{id} — batalkan: hapus tanda sakit/izin yang berasal dari surat ini (hadir hasil pindai tidak disentuh). */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $leave = StudentLeave::query()->with('student')->findOrFail($id);
        $this->myStudent($request, (string) $leave->student->uuid);

        DB::transaction(function () use ($leave): void {
            GateAttendance::query()->where('leave_id', $leave->id)->whereIn('status', ['sakit', 'izin'])->delete();
            GateAttendance::query()->where('leave_id', $leave->id)->update(['leave_id' => null]); // baris yang sudah diganti pindaian
            $leave->delete();
        });

        if ($leave->letter_path) {
            Storage::disk('local')->delete($leave->letter_path);
        }

        try {
            activity('wali-kelas')->causedBy($request->user('api'))->log("Wali kelas membatalkan {$leave->type} {$leave->student->full_name}");
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true]);
    }

    /** GET /me/leaves/{id}/letter — surat (hanya wali kelas siswa ybs). */
    public function letter(Request $request, int $id): StreamedResponse
    {
        $leave = StudentLeave::query()->with('student')->findOrFail($id);
        $this->myStudent($request, (string) $leave->student->uuid);
        abort_unless($leave->letter_path && Storage::disk('local')->exists($leave->letter_path), 404);

        return Storage::disk('local')->response($leave->letter_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
