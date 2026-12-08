<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\GateAttendance;
use App\Models\Student;
use App\Models\StudentPhoto;
use App\Support\GateAccess;
use App\Support\GateReportPdf;
use App\Support\GateReportService;
use App\Support\GateToken;
use App\Support\StudentPhotoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Absensi umum di gerbang: siswa menampilkan QR berganti, petugas (staf) memindai. */
class GateController extends Controller
{
    /** Siswa: token QR baru + status absen hari ini. */
    public function token(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 404);
        $s = Student::findOrFail($user->student_id);

        $today = GateAttendance::where('student_id', $s->id)->whereDate('date', now()->toDateString())->whereIn('status', ['hadir', 'terlambat'])->first();

        return response()->json(['data' => GateToken::make($s) + [
            'today' => $today ? ['time' => $today->scanned_at->format('H:i'), 'status' => $today->status] : null,
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** Siswa: status absen hari ini (dipanggil berkala oleh halaman QR agar langsung berubah setelah dipindai). */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 404);

        $today = GateAttendance::where('student_id', $user->student_id)->whereDate('date', now()->toDateString())
            ->whereIn('status', ['hadir', 'terlambat'])->first();

        return response()->json(['data' => ['today' => $today ? ['time' => $today->scanned_at->format('H:i'), 'status' => $today->status] : null]])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Petugas: memindai token siswa. */
    public function scan(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');
        $request->validate(['token' => ['required', 'string', 'max:200']]);

        $uuid = GateToken::verify((string) $request->input('token'));
        $student = $uuid ? Student::query()->where('uuid', $uuid)->first() : null;

        if (! $student) {
            return response()->json(['status' => 'invalid', 'message' => 'Kode tidak valid atau sudah kedaluwarsa. Minta siswa membuka ulang QR.']);
        }

        return $this->record($student, $user, 'qr');
    }

    /** Petugas: cari siswa (nama/NISN) untuk absen manual — siswa tanpa HP / baterai habis. */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';

        $rows = Student::query()->where(fn($w) => $w->where('full_name', 'ilike', $like)->orWhere('nisn', 'like', $like))
            ->orderBy('full_name')->limit(8)->get();

        $today = GateAttendance::whereIn('student_id', $rows->pluck('id'))->whereDate('date', now()->toDateString())->whereIn('status', ['hadir', 'terlambat'])->get()->keyBy('student_id');

        return response()->json(['data' => $rows->map(fn(Student $s) => [
            'id' => $s->uuid,
            'name' => $s->full_name,
            'nisn' => $s->nisn,
            'class' => $this->className($s),
            'photo' => $this->thumb($s),
            'today' => ($r = $today->get($s->id)) ? ['time' => $r->scanned_at->format('H:i'), 'status' => $r->status] : null,
        ])])->header('Cache-Control', 'no-store, private');
    }

    /** Petugas: catat absen manual (setelah mencocokkan wajah dengan foto). Ditandai method=manual. */
    public function manual(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');
        $data = $request->validate(['student' => ['required', 'string', 'max:64']]);

        $student = Student::query()->where('uuid', $data['student'])->firstOrFail();

        return $this->record($student, $user, 'manual');
    }

    /** Petugas: daftar yang tercatat masuk HARI INI (untuk memeriksa / menghapus yang keliru). */
    public function today(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');

        $year = AcademicYear::query()->where('is_active', true)->first();
        $rows = DB::table('gate_attendances as a')->join('students as s', 's.id', '=', 'a.student_id')
            ->leftJoin('student_enrollments as e', function ($j) use ($year) {
                $j->on('e.student_id', '=', 's.id')->where('e.academic_year_id', $year?->id ?? 0);
            })
            ->leftJoin('classrooms as c', 'c.id', '=', 'e.classroom_id')
            ->whereDate('a.date', now()->toDateString())->whereIn('a.status', ['hadir', 'terlambat'])
            ->orderByDesc('a.scanned_at')->limit(1000)
            ->get(['a.id', 's.full_name as name', 's.nisn', 'c.name as class', 'a.status', 'a.method', 'a.scanned_at']);

        return response()->json(['data' => $rows->map(fn($r) => [
            'id' => $r->id,
            'name' => $r->name,
            'nisn' => $r->nisn,
            'class' => $r->class,
            'status' => $r->status,
            'method' => $r->method ?? 'qr',
            'time' => substr((string) $r->scanned_at, 11, 5),
        ])->values()])->header('Cache-Control', 'no-store, private');
    }

    /** Petugas: hapus catatan masuk hari ini (satu atau banyak) bila keliru. Siswa bisa memindai ulang. */
    public function destroyMany(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);

        $rows = GateAttendance::query()->whereIn('id', $data['ids'])->whereDate('date', now()->toDateString())
            ->whereIn('status', ['hadir', 'terlambat'])->get();

        foreach ($rows as $row) {
            try {
                activity('absensi-gerbang')->performedOn($row)->causedBy($user)
                    ->withProperties(['student_id' => $row->student_id, 'status' => $row->status])->log('Catatan absensi gerbang dihapus petugas');
            } catch (Throwable $e) {
                report($e);
            }
            $row->delete();
        }

        return response()->json(['deleted' => $rows->count()]);
    }

    private function officer(Request $request)
    {
        $user = $request->user('api');
        abort_unless($user && GateAccess::allows($user), 403, 'Anda tidak sedang bertugas piket.');

        return $user;
    }

    /** Petugas: daftar kelas tahun ajaran aktif (untuk memilih kelas laporan). */
    public function classes(Request $request): JsonResponse
    {
        $this->officer($request);

        return response()->json(['data' => DB::table('classrooms as c')->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
            ->where('y.is_active', true)->orderBy('c.name')->get(['c.id', 'c.name'])]);
    }

    /** Petugas: ringkasan absensi per kelas pada suatu periode. */
    public function summary(Request $request): JsonResponse
    {
        $this->officer($request);
        $d = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);
        $r = GateReportService::build($d['from'], $d['to']);
        $r['classes'] = collect($r['classes'])->map(fn($c) => collect($c)->except('students')->all())->all();

        return response()->json(['data' => $r])->header('Cache-Control', 'no-store, private');
    }

    /** Petugas: unduh laporan PDF (kop sekolah + TTD petugas). */
    public function report(Request $request)
    {
        $user = $this->officer($request);
        $d = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'class' => ['nullable', 'string', 'max:20'],
            'officer' => ['nullable', 'string', 'max:120'],
            'nip' => ['nullable', 'string', 'max:60'],
        ]);
        $all = empty($d['class']) || $d['class'] === 'all';
        $report = GateReportService::build($d['from'], $d['to'], $all ? null : (int) $d['class']);
        $binary = GateReportPdf::make($report, (string) ($d['officer'] ?? $user->name), (string) ($d['nip'] ?? ''), $all, (string) $user->name);

        return response($binary, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'inline; filename="laporan-absensi-gerbang.pdf"']);
    }

    private function record(Student $student, $user, string $method): JsonResponse
    {
        $late = (string) config('grisa.gate_late_time', '07:00');
        $now = now();
        $status = $now->format('H:i') > $late ? 'terlambat' : 'hadir';

        try {
            $row = GateAttendance::query()->where('student_id', $student->id)->whereDate('date', $now->toDateString())->first();

            if ($row && in_array($row->status, ['sakit', 'izin', 'alpa'], true)) {
                // Sebelumnya ditandai tidak hadir oleh wali kelas, tetapi siswa ternyata hadir → pindaian menggantikan.
                $row->update(['scanned_at' => $now, 'status' => $status, 'scanned_by' => $user->id, 'method' => $method]);
                $row->wasRecentlyCreated = true;
            } elseif (! $row) {
                $row = GateAttendance::create(['student_id' => $student->id, 'date' => $now->toDateString(), 'scanned_at' => $now, 'status' => $status, 'scanned_by' => $user->id, 'method' => $method]);
            }
        } catch (QueryException) {
            $row = GateAttendance::where('student_id', $student->id)->whereDate('date', $now->toDateString())->firstOrFail();
        }

        return response()->json([
            'status' => $row->wasRecentlyCreated ? 'ok' : 'duplicate',
            'method' => $row->method ?? $method,
            'attendance' => ['time' => $row->scanned_at->format('H:i'), 'status' => $row->status],
            'student' => [
                'name' => $student->full_name,
                'nisn' => $student->nisn,
                'class' => $this->className($student),
                'photo' => $this->thumb($student),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function className(Student $s): ?string
    {
        try {
            $year = AcademicYear::query()->where('is_active', true)->first();

            return $year ? DB::table('student_enrollments as e')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
                ->where('e.student_id', $s->id)->where('e.academic_year_id', $year->id)->value('c.name') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Miniatur foto resmi (150×200) sebagai data URI, supaya petugas bisa mencocokkan wajah. */
    private function thumb(Student $s): ?string
    {
        try {
            $p = StudentPhoto::where('student_id', $s->id)->where('status', 'approved')->latest('id')->first();
            if (! $p || ! StudentPhotoService::disk()->exists($p->path)) {
                return null;
            }
            $src = @imagecreatefromstring(StudentPhotoService::disk()->get($p->path));
            if (! $src) {
                return null;
            }
            $dst = imagecreatetruecolor(150, 200);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, 150, 200, imagesx($src), imagesy($src));
            ob_start();
            imagejpeg($dst, null, 80);

            return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
        } catch (Throwable) {
            return null;
        }
    }
}
