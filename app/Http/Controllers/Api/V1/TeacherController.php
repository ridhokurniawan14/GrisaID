<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GuardianRelation;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Teacher;
use App\Support\GateReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** API khusus guru/wali kelas: biodata sendiri (baca saja), ringkasan kelas, dan melengkapi nomor WA orang tua. */
class TeacherController extends Controller
{
    private function teacher(Request $request): Teacher
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        return Teacher::query()->findOrFail($user->teacher_id);
    }

    /** GET /me/teacher-profile — biodata guru yang sedang masuk (tanpa NIK). */
    public function profile(Request $request): JsonResponse
    {
        $t = $this->teacher($request);

        return response()->json(['data' => [
            'name' => $t->full_name ?? $t->name,
            'nip' => $t->nip,
            'nuptk' => $t->nuptk,
            'email' => $t->email ?: $request->user('api')->email,
            'phone' => $t->phone,
            'gender' => $t->gender,
            'birth_place' => $t->birth_place,
            'birth_date' => $t->birth_date ? substr((string) $t->birth_date, 0, 10) : null,
            'employment_status' => $t->employment_status,
            'additional_duty' => $t->additional_duty,
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** GET /me/class-dashboard — ringkasan tiap kelas yang diwalikan: siswa, absensi gerbang hari ini & 7 hari, kelengkapan nomor ortu. */
    public function dashboard(Request $request): JsonResponse
    {
        $t = $this->teacher($request);
        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $year) {
            return response()->json(['data' => []]);
        }

        $classes = DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $t->id)->where('c.academic_year_id', $year->id)->orderBy('c.name')->get(['c.id', 'c.name']);

        $today = now()->toDateString();
        $days = collect(range(6, 0))->map(fn($i) => now()->subDays($i))->filter(fn($d) => GateReportService::isSchoolDay($d->toDateString()))->values();

        $out = $classes->map(function ($c) use ($year, $today, $days) {
            $students = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
                ->where('e.classroom_id', $c->id)->where('e.academic_year_id', $year->id)->whereNull('s.deleted_at')
                ->get(['s.id', 's.full_name', 's.gender']);
            $ids = $students->pluck('id');
            $total = $students->count();

            $att = DB::table('gate_attendances')->whereIn('student_id', $ids)
                ->whereDate('date', '>=', $days->first()?->toDateString() ?? $today)->get(['student_id', 'date', 'status', 'scanned_at']);
            $byDay = $att->groupBy(fn($r) => substr((string) $r->date, 0, 10));
            $todayRows = $byDay->get($today, collect())->keyBy('student_id');

            $guardianIds = StudentGuardian::query()->whereIn('student_id', $ids)->get()->filter(fn($g) => ContactsController::normalize($g->whatsapp) !== null)->pluck('student_id')->unique();

            return [
                'class' => ['id' => $c->id, 'name' => $c->name],
                'total' => $total,
                'male' => $students->filter(fn($s) => in_array((string) $s->gender, ['L', 'male'], true))->count(),
                'female' => $students->filter(fn($s) => in_array((string) $s->gender, ['P', 'female'], true))->count(),
                'parent_numbers' => $guardianIds->count(),
                'today' => [
                    'present' => $todayRows->where('status', 'hadir')->count(),
                    'late' => $todayRows->where('status', 'terlambat')->count(),
                    'absent' => $students->reject(fn($s) => $todayRows->has($s->id))->pluck('full_name')->sort()->values(),
                ],
                'week' => $days->map(function ($d) use ($byDay, $total) {
                    $n = $byDay->get($d->toDateString(), collect())->count();

                    return ['date' => $d->toDateString(), 'present' => $n, 'rate' => $total ? (int) round($n / $total * 100) : 0];
                })->values(),
            ];
        })->values();

        return response()->json(['data' => $out])->header('Cache-Control', 'no-store, private');
    }

    /** PUT /me/roster/{uuid}/guardian — wali kelas melengkapi/ubah nomor WA (dan nama bila data baru) orang tua siswa kelasnya. */
    public function saveGuardian(Request $request, string $uuid): JsonResponse
    {
        $t = $this->teacher($request);
        $user = $request->user('api');
        $data = $request->validate([
            'relation' => ['required', 'in:ayah,ibu,wali'],
            'phone' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:150'],
        ]);

        $student = Student::query()->where('uuid', $uuid)->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->first();

        $isMine = $year && DB::table('student_enrollments as e')
            ->join('homeroom_assignments as h', 'h.classroom_id', '=', 'e.classroom_id')
            ->where('e.student_id', $student->id)->where('e.academic_year_id', $year->id)->where('h.teacher_id', $t->id)->exists();
        abort_unless($isMine, 403, 'Siswa ini bukan di kelas yang Anda walikan.');

        $phone = trim((string) ($data['phone'] ?? ''));
        $normalized = $phone === '' ? null : ContactsController::normalize($phone);
        if ($phone !== '' && $normalized === null) {
            return response()->json(['message' => 'Nomor tidak valid. Contoh: 081234567890'], 422);
        }

        $rel = $data['relation'];
        $guardian = StudentGuardian::query()->where('student_id', $student->id)->where('relation', $rel)->first();

        if (! $guardian) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                return response()->json(['message' => 'Isi nama ' . $rel . ' terlebih dahulu (data baru).'], 422);
            }
            $guardian = new StudentGuardian();
            $guardian->forceFill(['student_id' => $student->id, 'relation' => GuardianRelation::from($rel), 'name' => $name]);
        }

        $before = $guardian->whatsapp;
        $guardian->whatsapp = $normalized;

        $hasPrimary = StudentGuardian::query()->where('student_id', $student->id)->where('is_primary_contact', true)
            ->when($guardian->exists, fn($q) => $q->where('id', '!=', $guardian->id))->exists();
        if ($normalized && ! $hasPrimary) {
            $guardian->is_primary_contact = true;
        }
        $guardian->save();

        try {
            activity('wali-kelas')->performedOn($student)->causedBy($user)
                ->withProperties(['relation' => $rel, 'old' => $before, 'new' => $normalized])
                ->log("Wali kelas memperbarui nomor WA {$rel} {$student->full_name}");
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['ok' => true, 'phone' => $normalized]);
    }

    private function myClass(Request $request, string $classId): object
    {
        $t = $this->teacher($request);
        $year = AcademicYear::query()->where('is_active', true)->first();
        $class = ($year && \Illuminate\Support\Str::isUuid($classId)) ? DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $t->id)->where('c.academic_year_id', $year->id)->where('c.uuid', $classId)->first(['c.id', 'c.name']) : null;
        abort_unless($class, 403, 'Kelas ini bukan kelas yang Anda walikan.');
        $class->year_id = $year->id;

        return $class;
    }

    private function classStudents(object $class)
    {
        return DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.classroom_id', $class->id)->where('e.academic_year_id', $class->year_id)->whereNull('s.deleted_at')
            ->orderBy('s.full_name')->get(['s.id', 's.uuid', 's.full_name', 's.nisn']);
    }

    /**
     * GET /me/class-attendance?class=&from=&to= — rekap per siswa: hadir, terlambat, sakit, izin, alpa.
     * "Hari sekolah" = tanggal (bukan Minggu) yang punya minimal satu catatan absensi gerbang di seluruh sekolah.
     * Alpa = hari sekolah tanpa catatan apa pun untuk siswa itu.
     */
    public function attendanceRecap(Request $request): JsonResponse
    {
        $request->validate(['class' => ['required'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $class = $this->myClass($request, (string) $request->query('class'));
        $to = $request->filled('to') ? min(now()->toDateString(), (string) $request->query('to')) : now()->toDateString();
        $from = $request->filled('from') ? (string) $request->query('from') : now()->startOfMonth()->toDateString();
        if ($from > $to) {
            $from = $to;
        }

        $days = DB::table('gate_attendances')->whereIn('status', ['hadir', 'terlambat'])->whereBetween('date', [$from, $to])->distinct()->pluck('date')
            ->map(fn($d) => substr((string) $d, 0, 10))->filter(fn($d) => GateReportService::isSchoolDay($d))->values();

        $students = $this->classStudents($class);
        $rows = DB::table('gate_attendances')->whereIn('student_id', $students->pluck('id'))->whereBetween('date', [$from, $to])
            ->get(['student_id', 'date', 'status'])->filter(fn($r) => $days->contains(substr((string) $r->date, 0, 10)))->groupBy('student_id');

        $out = $students->map(function ($s) use ($rows, $days) {
            $r = $rows->get($s->id, collect());
            $c = fn(string $st) => $r->where('status', $st)->count();
            $hadir = $c('hadir');
            $late = $c('terlambat');
            $sakit = $c('sakit');
            $izin = $c('izin');
            $alpa = max(0, $days->count() - $r->count());

            return ['id' => $s->uuid, 'name' => $s->full_name, 'nisn' => $s->nisn, 'hadir' => $hadir, 'terlambat' => $late, 'sakit' => $sakit, 'izin' => $izin, 'alpa' => $alpa];
        })->values();

        return response()->json(['data' => ['from' => $from, 'to' => $to, 'school_days' => $days->count(), 'students' => $out]])->header('Cache-Control', 'no-store, private');
    }

    /** GET /me/class-attendance/day?class=&date= — status tiap siswa pada satu tanggal. */
    public function attendanceDay(Request $request): JsonResponse
    {
        $request->validate(['class' => ['required'], 'date' => ['required', 'date']]);
        $class = $this->myClass($request, (string) $request->query('class'));
        $date = \Carbon\Carbon::parse((string) $request->query('date'))->toDateString();

        $students = $this->classStudents($class);
        $rows = DB::table('gate_attendances')->whereIn('student_id', $students->pluck('id'))->whereDate('date', $date)->get()->keyBy('student_id');

        return response()->json(['data' => ['date' => $date, 'students' => $students->map(function ($s) use ($rows) {
            $r = $rows->get($s->id);

            return [
                'id' => $s->uuid,
                'name' => $s->full_name,
                'nisn' => $s->nisn,
                'status' => $r->status ?? null,
                'method' => $r->method ?? null,
                'time' => ($r && in_array($r->status, ['hadir', 'terlambat'], true)) ? substr((string) $r->scanned_at, 11, 5) : null
            ];
        })->values()]])->header('Cache-Control', 'no-store, private');
    }

    /** PUT /me/class-attendance/day — wali kelas menandai Sakit/Izin (atau menghapus tandanya). Hadir hasil pindai tidak bisa diubah. */
    public function markAttendance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class' => ['required'],
            'date' => ['required', 'date'],
            'student' => ['required', 'string'],
            'status' => ['nullable', 'in:sakit,izin'],
        ]);
        $class = $this->myClass($request, (string) $data['class']);
        $date = \Carbon\Carbon::parse($data['date']);
        abort_if($date->isFuture() || $date->lt(now()->subDays(60)->startOfDay()), 422, 'Tanggal tidak valid (maksimal 60 hari ke belakang).');

        $student = $this->classStudents($class)->firstWhere('uuid', $data['student']);
        abort_unless($student, 403, 'Siswa bukan di kelas Anda.');

        $row = \App\Models\GateAttendance::query()->where('student_id', $student->id)->whereDate('date', $date->toDateString())->first();
        if ($row && in_array($row->status, ['hadir', 'terlambat'], true)) {
            return response()->json(['message' => 'Siswa ini sudah tercatat hadir lewat pemindaian.'], 422);
        }

        if (empty($data['status'])) {
            $row?->delete();
        } elseif ($row) {
            $row->update(['status' => $data['status'], 'scanned_by' => $request->user('api')->id, 'method' => 'wali']);
        } else {
            \App\Models\GateAttendance::create([
                'student_id' => $student->id,
                'date' => $date->toDateString(),
                'scanned_at' => $date->copy()->startOfDay(),
                'status' => $data['status'],
                'scanned_by' => $request->user('api')->id,
                'method' => 'wali',
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
