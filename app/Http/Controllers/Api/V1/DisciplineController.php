<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\Discipline;
use App\Support\DisciplineLetterPdf;
use App\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Poin pelanggaran / prestasi. Mencatat & menerbitkan SP: discipline.manage (Guru BK/Waka Kesiswaan).
 * Wali kelas: siswa kelasnya (baca). Siswa: poinnya sendiri (baca).
 */
class DisciplineController extends Controller
{
    private function me(Request $request): User
    {
        $u = $request->user('api');
        abort_unless($u && in_array($u->account_type, ['student', 'teacher', 'staff'], true), 403);

        return $u;
    }

    private function manage(User $u): bool
    {
        return Rbac::can($u, 'discipline.manage');
    }

    private function view(User $u): bool
    {
        return $this->manage($u) || Rbac::can($u, 'discipline.view');
    }

    private function requireManage(Request $request): User
    {
        $u = $this->me($request);
        abort_unless($this->manage($u), 403, 'Hanya Guru BK / Waka Kesiswaan yang dapat mengelola poin.');

        return $u;
    }

    private function requireView(Request $request): User
    {
        $u = $this->me($request);
        abort_unless($this->view($u), 403, 'Tidak punya hak akses.');

        return $u;
    }

    private function log(User $u, string $text, array $props = []): void
    {
        try {
            activity('poin-siswa')->causedBy($u)->withProperties($props)->log($text);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function student(string $uuid): Student
    {
        abort_unless(Str::isUuid($uuid), 404);

        return Student::query()->where('uuid', $uuid)->first() ?? abort(404, 'Siswa tidak ditemukan.');
    }

    /** Apakah wali kelas dari siswa ini (kelas tahun ajaran aktif). */
    private function isHomeroomOf(User $u, Student $s): bool
    {
        $year = AcademicYear::query()->where('is_active', true)->first();

        return $u->teacher_id && $year && DB::table('student_enrollments as e')->join('homeroom_assignments as h', 'h.classroom_id', '=', 'e.classroom_id')
            ->where('e.student_id', $s->id)->where('e.academic_year_id', $year->id)->where('h.teacher_id', $u->teacher_id)->exists();
    }

    /** GET /me/discipline/meta */
    public function meta(Request $request): JsonResponse
    {
        $this->requireView($request);

        return response()->json(['data' => [
            'types' => DB::table('discipline_types')->where('is_active', true)->orderBy('kind')->orderBy('sort')->get(['id', 'name', 'kind', 'points']),
            'levels' => DB::table('discipline_levels')->orderBy('min_points')->get(['id', 'name', 'min_points']),
        ]]);
    }

    /** GET /me/discipline/students?q= — cari siswa aktif untuk dicatat. */
    public function students(Request $request): JsonResponse
    {
        $this->requireManage($request);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $rows = Student::query()->where('status', StudentStatus::Active->value)->where('full_name', 'ilike', $like)->orderBy('full_name')->limit(8)->get();
        $cls = Discipline::classes($rows->pluck('id'));

        return response()->json(['data' => $rows->map(fn (Student $s): array => ['uuid' => $s->uuid, 'name' => $s->full_name, 'class' => $cls[$s->id] ?? null])->values()]);
    }

    /** GET /me/discipline/overview?q=&filter=&page= */
    public function overview(Request $request): JsonResponse
    {
        $this->requireView($request);
        $q = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('filter', 'all');
        $per = max(1, min(30, (int) $request->query('per_page', 15)));
        $suggest = Discipline::suggest();

        if ($filter === 'suggest') {
            return response()->json(['data' => $suggest, 'meta' => ['page' => 1, 'pages' => 1, 'total' => count($suggest), 'size' => count($suggest)], 'suggest_count' => count($suggest)]);
        }

        $incl = $request->boolean('include_inactive');
        $base = DB::table('students as s')->when(! $incl, fn ($x) => $x->where('s.status', StudentStatus::Active->value));
        if ($q !== '') {
            abort_if(mb_strlen($q) < 2, 422, 'Ketik minimal 2 huruf.');
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $base->leftJoinSub(Discipline::totalsQuery(), 't', 't.student_id', '=', 's.id')->where('s.full_name', 'ilike', $like);
        } else {
            $base->joinSub(Discipline::totalsQuery(), 't', 't.student_id', '=', 's.id')->where('t.pts', '>', 0);
        }

        $page = $base->orderByRaw('coalesce(t.pts, 0) desc')->orderBy('s.full_name')->paginate($per, ['s.id', 's.uuid', 's.full_name', 's.status', DB::raw('coalesce(t.pts, 0) as pts')]);
        $ids = collect($page->items())->pluck('id');
        $st = Discipline::status($ids);
        $cls = Discipline::classes($ids);

        return response()->json([
            'data' => collect($page->items())->map(fn ($r): array => ['uuid' => $r->uuid, 'name' => $r->full_name, 'class' => $cls[$r->id] ?? null, 'inactive' => $r->status !== StudentStatus::Active->value, 'status_label' => $r->status !== StudentStatus::Active->value ? Str::headline((string) $r->status) : null] + collect($st[$r->id])->only(['total', 'level', 'needs_letter'])->all())->values(),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total(), 'size' => $per],
            'suggest_count' => count($suggest),
        ]);
    }

    /** GET /me/discipline/students/{uuid} — rincian poin satu siswa (BK/KS, wali kelas siswa itu, atau siswa sendiri). */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $u = $this->me($request);
        $s = $this->student($uuid);
        $role = $this->view($u) ? 'view' : ($u->student_id === $s->id ? 'self' : ($this->isHomeroomOf($u, $s) ? 'wali' : null));
        abort_unless($role, 403, 'Tidak punya hak akses.');

        $st = Discipline::status(collect([$s->id]))[$s->id];
        $records = DB::table('discipline_records as r')->leftJoin('users as us', 'us.id', '=', 'r.recorded_by')->where('r.student_id', $s->id)
            ->when($role !== 'view', fn ($x) => $x->whereNull('r.voided_at'))->orderByDesc('r.occurred_on')->orderByDesc('r.id')->limit(100)
            ->get(['r.uuid', 'r.kind', 'r.type_name', 'r.points', 'r.occurred_on', 'r.note', 'r.voided_at', 'r.void_reason', 'us.name as by', 'r.report_id']);

        return response()->json(['data' => [
            'student' => ['uuid' => $s->uuid, 'name' => $s->full_name, 'nisn' => $s->nisn, 'class' => Discipline::classes(collect([$s->id]))[$s->id] ?? null],
            'role' => $role, 'can_manage' => $this->manage($u), 'inactive' => ($s->status instanceof \BackedEnum ? $s->status->value : (string) $s->status) !== StudentStatus::Active->value,
            'total' => $st['total'], 'level' => $st['level'], 'needs_letter' => $st['needs_letter'], 'suggested_level_id' => $st['level_id'],
            'levels' => $this->view($u) ? DB::table('discipline_levels')->orderBy('min_points')->get(['id', 'name', 'min_points']) : [],
            'records' => $records,
            'letters' => DB::table('discipline_letters as l')->where('l.student_id', $s->id)->orderByDesc('l.id')->get(['l.uuid', 'l.level_name', 'l.number', 'l.issued_on', 'l.points_at_issue']),
        ]]);
    }

    /** POST /me/discipline/records — catat poin untuk satu/lebih siswa. */
    public function store(Request $request): JsonResponse
    {
        $u = $this->requireManage($request);
        $d = $request->validate([
            'type_id' => ['required', 'integer', Rule::exists('discipline_types', 'id')->where('is_active', true)],
            'students' => ['required', 'array', 'min:1', 'max:30'],
            'students.*' => ['required', 'string', 'max:64'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
            'report_uuid' => ['nullable', 'string', 'max:64'],
        ]);

        $type = DB::table('discipline_types')->where('id', $d['type_id'])->first();
        $students = Student::query()->where('status', StudentStatus::Active->value)->whereIn('uuid', array_unique($d['students']))->get();
        abort_if($students->isEmpty(), 422, 'Siswa tidak ditemukan.');
        $reportId = filled($d['report_uuid'] ?? null) && Str::isUuid($d['report_uuid']) ? DB::table('incident_reports')->where('uuid', $d['report_uuid'])->value('id') : null;

        DB::transaction(function () use ($students, $type, $d, $u, $reportId): void {
            foreach ($students as $s) {
                DB::table('discipline_records')->insert([
                    'uuid' => (string) Str::uuid(), 'student_id' => $s->id, 'type_id' => $type->id, 'kind' => $type->kind, 'type_name' => $type->name, 'points' => $type->points,
                    'occurred_on' => $d['occurred_on'], 'note' => filled($d['note'] ?? null) ? trim(strip_tags($d['note'])) : null, 'report_id' => $reportId,
                    'recorded_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        $this->log($u, 'Catat poin: '.$type->name.' ('.$type->points.') untuk '.$students->count().' siswa', ['type' => $type->name]);

        return response()->json(['message' => $students->count().' siswa dicatat.', 'count' => $students->count()], 201);
    }

    /** POST /me/discipline/records/{uuid}/void — batalkan catatan (tidak dihapus, tetap tercatat di riwayat). */
    public function void(Request $request, string $uuid): JsonResponse
    {
        $u = $this->requireManage($request);
        abort_unless(Str::isUuid($uuid), 404);
        $d = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        $r = DB::table('discipline_records')->where('uuid', $uuid)->first() ?? abort(404);
        abort_if($r->voided_at, 422, 'Catatan sudah dibatalkan.');

        DB::table('discipline_records')->where('id', $r->id)->update(['voided_at' => now(), 'voided_by' => $u->id, 'void_reason' => trim($d['reason']), 'updated_at' => now()]);
        $this->log($u, 'Batalkan poin: '.$r->type_name, ['student_id' => $r->student_id, 'reason' => $d['reason']]);

        return response()->json(['message' => 'Catatan dibatalkan.']);
    }

    /** POST /me/discipline/students/{uuid}/letters — terbitkan SP/DO. */
    public function issue(Request $request, string $uuid): JsonResponse
    {
        $u = $this->requireManage($request);
        $s = $this->student($uuid);
        $d = $request->validate(['level_id' => ['required', 'integer', 'exists:discipline_levels,id'], 'note' => ['nullable', 'string', 'max:500']]);
        $lv = DB::table('discipline_levels')->where('id', $d['level_id'])->first();
        $st = Discipline::status(collect([$s->id]))[$s->id];

        $today = now('Asia/Jakarta');
        $seq = DB::table('discipline_letters')->whereYear('issued_on', $today->year)->count() + 1;
        $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$today->month - 1];
        $luuid = (string) Str::uuid();

        DB::table('discipline_letters')->insert([
            'uuid' => $luuid, 'student_id' => $s->id, 'level_id' => $lv->id, 'level_name' => $lv->name, 'title' => $lv->letter_title, 'level_min' => $lv->min_points,
            'points_at_issue' => $st['total'], 'number' => str_pad((string) $seq, 3, '0', STR_PAD_LEFT).'/'.Str::upper(Str::replace(' ', '', $lv->name)).'/'.$roman.'/'.$today->year,
            'issued_on' => $today->toDateString(), 'note' => filled($d['note'] ?? null) ? trim($d['note']) : null, 'issued_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->log($u, 'Terbitkan '.$lv->name.' untuk '.$s->full_name, ['student_id' => $s->id]);

        return response()->json(['data' => ['uuid' => $luuid]], 201);
    }

    /** GET /me/discipline/letters/{uuid}/pdf */
    public function letterPdf(Request $request, string $uuid)
    {
        $u = $this->requireView($request);
        abort_unless(Str::isUuid($uuid), 404);
        $l = DB::table('discipline_letters')->where('uuid', $uuid)->first() ?? abort(404);
        $s = Student::query()->findOrFail($l->student_id);

        $rows = DB::table('discipline_records')->where('student_id', $s->id)->whereNull('voided_at')->orderBy('occurred_on')->orderBy('id')->get(['kind', 'type_name', 'points', 'occurred_on', 'note']);
        $kepsek = User::query()->role('kepala_sekolah')->whereNotNull('teacher_id')->first();
        $kt = $kepsek ? Teacher::query()->find($kepsek->teacher_id) : null;
        $issuer = $l->issued_by ? User::query()->whereKey($l->issued_by)->value('name') : $u->name;

        $binary = DisciplineLetterPdf::make([
            'letter' => $l, 'student' => ['name' => $s->full_name, 'nisn' => $s->nisn, 'class' => Discipline::classes(collect([$s->id]))[$s->id] ?? '-'],
            'records' => $rows, 'issuer' => $issuer, 'principal' => (string) ($kt?->full_name ?: config('grisa.principal_name', '')), 'principal_nip' => (string) ($kt?->getAttribute('nip') ?: config('grisa.principal_nip', '')),
        ]);

        return response($binary, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.Str::slug($l->level_name.'-'.$s->full_name).'.pdf"']);
    }

    /** GET /me/discipline/report/{uuid}/students — siswa pada laporan (untuk mengisi form dari laporan BK). */
    public function reportStudents(Request $request, string $uuid): JsonResponse
    {
        $this->requireManage($request);
        abort_unless(Str::isUuid($uuid), 404);
        $rid = DB::table('incident_reports')->where('uuid', $uuid)->value('id') ?? abort(404);
        $rows = DB::table('incident_report_students as rs')->join('students as s', 's.id', '=', 'rs.student_id')->where('rs.report_id', $rid)->where('s.status', StudentStatus::Active->value)->get(['s.id', 's.uuid', 's.full_name', 'rs.role']);
        $cls = Discipline::classes($rows->pluck('id'));

        return response()->json(['data' => $rows->map(fn ($r): array => ['uuid' => $r->uuid, 'name' => $r->full_name, 'class' => $cls[$r->id] ?? null, 'role' => $r->role])->values()]);
    }

    /** GET /me/discipline/mine — poin saya (siswa). */
    public function mine(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($u->account_type === 'student' && $u->student_id, 404, 'Bukan akun siswa.');
        $st = Discipline::status(collect([$u->student_id]))[$u->student_id];
        $next = Discipline::levels()->first(fn ($l): bool => $l->min_points > $st['total']);

        return response()->json(['data' => [
            'total' => $st['total'], 'level' => $st['level'], 'next' => $next ? ['name' => $next->name, 'min' => $next->min_points] : null,
            'records' => DB::table('discipline_records')->where('student_id', $u->student_id)->whereNull('voided_at')->orderByDesc('occurred_on')->orderByDesc('id')->limit(100)->get(['kind', 'type_name', 'points', 'occurred_on', 'note']),
            'letters' => DB::table('discipline_letters')->where('student_id', $u->student_id)->orderByDesc('id')->get(['level_name', 'issued_on']),
        ]]);
    }

    /** GET /me/discipline/homeroom — siswa berpoin di kelas yang saya walikan. */
    public function homeroom(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $year = AcademicYear::query()->where('is_active', true)->first();
        if (! $u->teacher_id || ! $year) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('students as s')->join('student_enrollments as e', function ($j) use ($year): void {
            $j->on('e.student_id', '=', 's.id')->where('e.academic_year_id', $year->id);
        })->join('homeroom_assignments as h', 'h.classroom_id', '=', 'e.classroom_id')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')
            ->joinSub(Discipline::totalsQuery(), 't', 't.student_id', '=', 's.id')->where('h.teacher_id', $u->teacher_id)->when(! $request->boolean('include_inactive'), fn ($x) => $x->where('s.status', StudentStatus::Active->value))->where('t.pts', '>', 0)
            ->orderByDesc('t.pts')->limit(100)->get(['s.id', 's.uuid', 's.full_name', 's.status', 'c.name as class', 't.pts']);

        $st = Discipline::status($rows->pluck('id'));
        $recs = DB::table('discipline_records')->whereIn('student_id', $rows->pluck('id'))->whereNull('voided_at')->orderByDesc('occurred_on')->orderByDesc('id')->get(['student_id', 'kind', 'type_name', 'points', 'occurred_on'])->groupBy('student_id');

        return response()->json(['data' => $rows->map(fn ($r): array => [
            'uuid' => $r->uuid, 'name' => $r->full_name, 'class' => $r->class, 'inactive' => $r->status !== StudentStatus::Active->value, 'status_label' => $r->status !== StudentStatus::Active->value ? Str::headline((string) $r->status) : null, 'total' => $st[$r->id]['total'], 'level' => $st[$r->id]['level'],
            'records' => ($recs[$r->id] ?? collect())->take(8)->values(),
        ])->values()]);
    }
}