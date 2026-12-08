<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\User;
use App\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Laporan siswa/guru (perundungan dll.). Pelapor: siswa & guru (boleh anonim). Penanganan: BK (reports.handle).
 * Kepala sekolah (reports.view) hanya melihat. Wali kelas hanya menerima "pesan untuk wali kelas" bila BK memutuskan.
 */
class ReportController extends Controller
{
    private const STATUSES = ['baru', 'diterima', 'diproses', 'selesai', 'ditolak'];
    private const SEVERITIES = ['ringan', 'sedang', 'berat'];

    private function me(Request $request): User
    {
        $u = $request->user('api');
        abort_unless($u && in_array($u->account_type, ['student', 'teacher', 'staff'], true), 403);

        return $u;
    }

    private function canHandle(User $u): bool
    {
        return Rbac::can($u, 'reports.handle');
    }

    private function canView(User $u): bool
    {
        return $this->canHandle($u) || Rbac::can($u, 'reports.view');
    }

    /** @param  Collection<int, int|string>  $ids  @return Collection<int|string, string> student_id => nama kelas */
    private function classes(Collection $ids): Collection
    {
        $year = AcademicYear::query()->where('is_active', true)->first();

        return $year && $ids->isNotEmpty()
            ? DB::table('student_enrollments as e')->join('classrooms as c', 'c.id', '=', 'e.classroom_id')->where('e.academic_year_id', $year->id)->whereIn('e.student_id', $ids)->pluck('c.name', 'e.student_id')
            : collect();
    }

    /** GET /me/reports/meta */
    public function meta(Request $request): JsonResponse
    {
        $this->me($request);

        return response()->json(['data' => ['categories' => DB::table('report_categories')->where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name'])]]);
    }

    /** GET /me/reports/students?q= — pencarian siswa (nama + kelas saja) untuk dipilih sebagai terlapor/korban. */
    public function students(Request $request): JsonResponse
    {
        $this->me($request);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 3) {
            return response()->json(['data' => []]);
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $rows = Student::query()->where('status', StudentStatus::Active->value)->where('full_name', 'ilike', $like)->orderBy('full_name')->limit(8)->get();
        $cls = $this->classes($rows->pluck('id'));

        return response()->json(['data' => $rows->map(fn(Student $s): array => ['uuid' => $s->uuid, 'name' => $s->full_name, 'class' => $cls[$s->id] ?? null])->values()]);
    }

    /** POST /me/reports (multipart) */
    public function store(Request $request): JsonResponse
    {
        $u = $this->me($request);

        $in = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('report_categories', 'id')->where('is_active', true)],
            'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'place' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:10', 'max:4000'],
            'is_anonymous' => ['nullable', 'boolean'],
            'students' => ['nullable', 'array', 'max:10'],
            'students.*.uuid' => ['required', 'string', 'max:64'],
            'students.*.role' => ['required', Rule::in(['terlapor', 'korban'])],
            'files' => ['nullable', 'array', 'max:3'],
            'files.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $key = 'incident-report:' . $u->id;
        abort_if(RateLimiter::tooManyAttempts($key, 10), 429, 'Batas laporan hari ini sudah tercapai. Coba lagi besok.');
        RateLimiter::hit($key, 86400);

        $anon = (bool) ($in['is_anonymous'] ?? false);
        $map = collect($in['students'] ?? [])->unique('uuid');
        $ids = Student::query()->where('status', StudentStatus::Active->value)->whereIn('uuid', $map->pluck('uuid'))->pluck('id', 'uuid');

        $id = DB::transaction(function () use ($in, $u, $anon, $map, $ids, $request): int {
            $rid = DB::table('incident_reports')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'category_id' => $in['category_id'],
                'reporter_user_id' => $anon ? null : $u->id,
                'is_anonymous' => $anon,
                'incident_date' => $in['incident_date'],
                'place' => $in['place'] ?? null,
                'description' => trim(strip_tags($in['description'])),
                'status' => 'baru',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('incident_reports')->where('id', $rid)->update(['ticket' => 'LP-' . now('Asia/Jakarta')->format('Y') . '-' . str_pad((string) $rid, 4, '0', STR_PAD_LEFT)]);

            foreach ($map as $m) {
                if (isset($ids[$m['uuid']])) {
                    DB::table('incident_report_students')->insertOrIgnore(['report_id' => $rid, 'student_id' => $ids[$m['uuid']], 'role' => $m['role']]);
                }
            }

            foreach ($request->file('files', []) as $f) {
                $path = $f->store('reports/' . now()->format('Y/m'), 'local');
                DB::table('incident_report_files')->insert(['report_id' => $rid, 'path' => $path, 'name' => Str::limit($f->getClientOriginalName(), 140, ''), 'size' => (int) $f->getSize(), 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('incident_report_notes')->insert(['report_id' => $rid, 'user_id' => null, 'kind' => 'status', 'body' => 'Laporan dibuat' . ($anon ? ' (pelapor anonim)' : ''), 'created_at' => now(), 'updated_at' => now()]);

            return $rid;
        });

        return response()->json(['data' => ['ticket' => DB::table('incident_reports')->where('id', $id)->value('ticket'), 'anonymous' => $anon]], 201);
    }

    /** GET /me/reports/mine — laporan yang saya buat (yang tidak anonim). */
    public function mine(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $rows = DB::table('incident_reports as r')->join('report_categories as c', 'c.id', '=', 'r.category_id')->where('r.reporter_user_id', $u->id)
            ->orderByDesc('r.id')->limit(50)->get(['r.ticket', 'c.name as category', 'r.incident_date', 'r.status', 'r.reply_to_reporter']);

        return response()->json(['data' => $rows]);
    }

    /** GET /me/reports/homeroom — pesan BK untuk wali kelas (hanya siswa di kelas yang diwalikan). */
    public function homeroom(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $year = AcademicYear::query()->where('is_active', true)->first();

        if (! $u->teacher_id || ! $year) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('incident_reports as r')->join('report_categories as c', 'c.id', '=', 'r.category_id')
            ->join('incident_report_students as rs', 'rs.report_id', '=', 'r.id')->join('students as s', 's.id', '=', 'rs.student_id')
            ->join('student_enrollments as e', function ($j) use ($year): void {
                $j->on('e.student_id', '=', 's.id')->where('e.academic_year_id', $year->id);
            })->join('homeroom_assignments as h', 'h.classroom_id', '=', 'e.classroom_id')->join('classrooms as cl', 'cl.id', '=', 'e.classroom_id')
            ->where('h.teacher_id', $u->teacher_id)->where('r.notify_homeroom', true)->whereIn('r.status', ['diterima', 'diproses', 'selesai'])
            ->orderByDesc('r.id')->limit(50)
            ->get(['r.ticket', 'c.name as category', 'r.incident_date', 'r.status', 'r.homeroom_note', 's.full_name as student', 'cl.name as class', 'rs.role']);

        return response()->json(['data' => $rows]);
    }

    /** GET /me/reports/inbox?status=&q=&page= — (BK/Waka/KS) daftar laporan. */
    public function inbox(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canView($u), 403, 'Tidak punya hak akses.');

        $status = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));
        $per = max(1, min(30, (int) $request->query('per_page', 15)));

        $base = DB::table('incident_reports as r')->join('report_categories as c', 'c.id', '=', 'r.category_id');
        $counts = (clone $base)->select('r.status', DB::raw('count(*) as n'))->groupBy('r.status')->pluck('n', 'status');

        $query = (clone $base)->when(in_array($status, self::STATUSES, true), fn($x) => $x->where('r.status', $status))
            ->when($q !== '', function ($x) use ($q): void {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $x->where(fn($w) => $w->where('r.ticket', 'ilike', $like)->orWhere('c.name', 'ilike', $like)
                    ->orWhereExists(fn($e) => $e->select(DB::raw(1))->from('incident_report_students as rs')->join('students as s', 's.id', '=', 'rs.student_id')->whereColumn('rs.report_id', 'r.id')->where('s.full_name', 'ilike', $like)));
            })->orderByRaw("case r.status when 'baru' then 0 else 1 end")->orderByDesc('r.id');

        $page = $query->paginate($per, ['r.id', 'r.uuid', 'r.ticket', 'c.name as category', 'r.incident_date', 'r.status', 'r.severity', 'r.is_anonymous', 'r.created_at']);
        $names = DB::table('incident_report_students as rs')->join('students as s', 's.id', '=', 'rs.student_id')->whereIn('rs.report_id', collect($page->items())->pluck('id'))
            ->get(['rs.report_id', 's.full_name', 'rs.role'])->groupBy('report_id');

        return response()->json([
            'data' => collect($page->items())->map(fn($r): array => [
                'uuid' => $r->uuid,
                'ticket' => $r->ticket,
                'category' => $r->category,
                'date' => $r->incident_date,
                'status' => $r->status,
                'severity' => $r->severity,
                'anonymous' => (bool) $r->is_anonymous,
                'students' => ($names[$r->id] ?? collect())->map(fn($n): string => $n->full_name)->take(3)->values(),
                'students_total' => count($names[$r->id] ?? []),
            ])->values(),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total(), 'size' => $per],
            'counts' => ['all' => $counts->sum()] + collect(self::STATUSES)->mapWithKeys(fn($s): array => [$s => (int) ($counts[$s] ?? 0)])->all(),
            'can_handle' => $this->canHandle($u),
        ]);
    }

    private function find(string $uuid): object
    {
        abort_unless(Str::isUuid($uuid), 404);

        return DB::table('incident_reports')->where('uuid', $uuid)->first() ?? abort(404, 'Laporan tidak ditemukan.');
    }

    /** GET /me/reports/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canView($u), 403, 'Tidak punya hak akses.');
        $r = $this->find($uuid);

        $students = DB::table('incident_report_students as rs')->join('students as s', 's.id', '=', 'rs.student_id')->where('rs.report_id', $r->id)->get(['s.id', 's.full_name', 'rs.role']);
        $cls = $this->classes($students->pluck('id'));
        $reporter = null;

        if ($r->reporter_user_id && ($ru = User::query()->find($r->reporter_user_id))) {
            $reporter = ['name' => $ru->name, 'type' => $ru->account_type === 'student' ? 'Siswa' : 'Guru', 'class' => $ru->student_id ? ($this->classes(collect([$ru->student_id]))[$ru->student_id] ?? null) : null];
        }

        return response()->json(['data' => [
            'uuid' => $r->uuid,
            'ticket' => $r->ticket,
            'category' => DB::table('report_categories')->where('id', $r->category_id)->value('name'),
            'date' => $r->incident_date,
            'place' => $r->place,
            'description' => $r->description,
            'status' => $r->status,
            'severity' => $r->severity,
            'anonymous' => (bool) $r->is_anonymous,
            'reporter' => $reporter,
            'reply_to_reporter' => $r->reply_to_reporter,
            'homeroom_note' => $r->homeroom_note,
            'notify_homeroom' => (bool) $r->notify_homeroom,
            'handler' => $r->handler_id ? User::query()->whereKey($r->handler_id)->value('name') : null,
            'created_at' => (string) $r->created_at,
            'students' => $students->map(fn($s): array => ['name' => $s->full_name, 'class' => $cls[$s->id] ?? null, 'role' => $s->role])->values(),
            'files' => DB::table('incident_report_files')->where('report_id', $r->id)->get(['id', 'name', 'size']),
            'notes' => DB::table('incident_report_notes as n')->leftJoin('users as us', 'us.id', '=', 'n.user_id')->where('n.report_id', $r->id)->orderBy('n.id')->get(['n.kind', 'n.body', 'us.name as by', 'n.created_at']),
            'can_handle' => $this->canHandle($u),
        ]]);
    }

    private function log(User $u, int $reportId, string $kind, string $body): void
    {
        DB::table('incident_report_notes')->insert(['report_id' => $reportId, 'user_id' => $u->id, 'kind' => $kind, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
        try {
            activity('laporan-siswa')->causedBy($u)->withProperties(['report_id' => $reportId, 'kind' => $kind])->log($body);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** POST /me/reports/{uuid}/status — (BK) ACC / proses / selesai / tolak + balasan & pesan wali kelas. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canHandle($u), 403, 'Hanya BK yang dapat memproses laporan.');
        $r = $this->find($uuid);

        $d = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'severity' => ['nullable', Rule::in(self::SEVERITIES)],
            'reply_to_reporter' => ['nullable', 'string', 'max:1000'],
            'homeroom_note' => ['nullable', 'string', 'max:1000'],
            'notify_homeroom' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($d['status'] === 'ditolak' && blank($d['note'] ?? null) && blank($d['reply_to_reporter'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Isi alasan penolakan pada kolom catatan.']);
        }
        if (($d['notify_homeroom'] ?? false) && blank($d['homeroom_note'] ?? null)) {
            throw ValidationException::withMessages(['homeroom_note' => 'Isi pesan untuk wali kelas.']);
        }

        DB::transaction(function () use ($r, $u, $d): void {
            $closed = in_array($d['status'], ['selesai', 'ditolak'], true);
            DB::table('incident_reports')->where('id', $r->id)->update([
                'status' => $d['status'],
                'severity' => $d['severity'] ?? $r->severity,
                'handler_id' => $u->id,
                'reply_to_reporter' => $d['reply_to_reporter'] ?? null,
                'homeroom_note' => $d['homeroom_note'] ?? null,
                'notify_homeroom' => (bool) ($d['notify_homeroom'] ?? false),
                'decided_at' => $r->decided_at ?? ($d['status'] !== 'baru' ? now() : null),
                'closed_at' => $closed ? now() : null,
                'updated_at' => now(),
            ]);

            if ($d['status'] !== $r->status) {
                $this->log($u, $r->id, 'status', 'Status: ' . $r->status . ' → ' . $d['status']);
            }
            if (filled($d['note'] ?? null)) {
                $this->log($u, $r->id, 'catatan', trim((string) $d['note']));
            }
        });

        return response()->json(['message' => 'Tersimpan.']);
    }

    /** POST /me/reports/{uuid}/notes — (BK) catatan tindak lanjut (rahasia). */
    public function note(Request $request, string $uuid): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canHandle($u), 403, 'Hanya BK yang dapat menambah catatan.');
        $r = $this->find($uuid);
        $d = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->log($u, $r->id, 'catatan', trim($d['note']));

        return response()->json(['message' => 'Catatan ditambahkan.'], 201);
    }

    /** GET /me/reports/{uuid}/files/{id} — lampiran (hanya BK/Waka/KS). */
    public function file(Request $request, string $uuid, int $id)
    {
        $u = $this->me($request);
        abort_unless($this->canView($u), 403, 'Tidak punya hak akses.');
        $r = $this->find($uuid);
        $f = DB::table('incident_report_files')->where(['id' => $id, 'report_id' => $r->id])->first() ?? abort(404);
        abort_unless(Storage::disk('local')->exists($f->path), 404);

        return response()->file(Storage::disk('local')->path($f->path), ['Cache-Control' => 'private, no-store', 'Content-Disposition' => 'inline']);
    }
    /** Hapus laporan + lampirannya dari disk (hanya yang berstatus ditolak). */
    private function purge(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        foreach (DB::table('incident_report_files')->whereIn('report_id', $ids)->pluck('path') as $path) {
            Storage::disk('local')->delete($path);
        }

        return DB::table('incident_reports')->whereIn('id', $ids)->delete(); // siswa, lampiran, catatan ikut terhapus (cascade)
    }

    /** DELETE /me/reports/{uuid} — (BK) hapus laporan yang ditolak. */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canHandle($u), 403, 'Hanya BK yang dapat menghapus laporan.');
        $r = $this->find($uuid);
        abort_unless($r->status === 'ditolak', 422, 'Hanya laporan berstatus Ditolak yang bisa dihapus.');
        $this->purge([$r->id]);
        try {
            activity('laporan-siswa')->causedBy($u)->withProperties(['ticket' => $r->ticket])->log('Hapus laporan ditolak ' . $r->ticket);
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'Laporan dihapus.']);
    }

    /** POST /me/reports/purge-rejected — (BK) hapus semua laporan yang ditolak. */
    public function purgeRejected(Request $request): JsonResponse
    {
        $u = $this->me($request);
        abort_unless($this->canHandle($u), 403, 'Hanya BK yang dapat menghapus laporan.');
        $ids = DB::table('incident_reports')->where('status', 'ditolak')->pluck('id')->all();
        $n = $this->purge($ids);
        try {
            activity('laporan-siswa')->causedBy($u)->withProperties(['count' => $n])->log('Hapus semua laporan ditolak (' . $n . ')');
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['message' => $n . ' laporan dihapus.', 'deleted' => $n]);
    }
}
