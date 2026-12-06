<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\TeacherReviewPeriod;
use App\Models\TeacherReviewQuestion;
use App\Support\Rbac;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Ulasan guru (anonim) oleh siswa, dengan pertanyaan berbintang yang dikelola admin.
 * Jawaban tidak menyimpan siswa maupun waktu; hasil baru tampil bila responden >= batas minimum.
 */
class TeacherReviewController extends Controller
{
    private function min(): int
    {
        return max(1, (int) config('grisa.review_min_responses', 5));
    }

    private function today(): string
    {
        return now('Asia/Jakarta')->toDateString();
    }

    private function openPeriod(): ?TeacherReviewPeriod
    {
        return TeacherReviewPeriod::query()->where('opens_on', '<=', $this->today())->where('closes_on', '>=', $this->today())->orderByDesc('id')->first();
    }

    private function student(Request $request): object
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'student' && $user->student_id, 403, 'Hanya untuk siswa.');

        return $user;
    }

    private function classroomOf(object $user, TeacherReviewPeriod $p): ?int
    {
        $year = Semester::query()->find($p->semester_id)?->academic_year_id;

        return $year ? DB::table('student_enrollments')->where('student_id', $user->student_id)->where('academic_year_id', $year)->value('classroom_id') : null;
    }

    /**
     * Pasangan kelas + mapel + guru pada semester (dari jadwal dan beban mengajar).
     *
     * @return Collection<int, object{classroom_id:int,subject_id:int,teacher_id:string}>
     */
    private function targets(int $semesterId): Collection
    {
        $a = DB::table('schedule_entries')->where('semester_id', $semesterId)->whereNotNull('subject_id')->whereNotNull('teacher_id')->select('classroom_id', 'subject_id', 'teacher_id');
        $b = DB::table('teaching_assignments')->where('semester_id', $semesterId)->select('classroom_id', 'subject_id', 'teacher_id');

        return $a->union($b)->get();
    }

    private function periodInfo(TeacherReviewPeriod $p): array
    {
        return ['id' => $p->id, 'title' => $p->title, 'opens_on' => $p->opens_on->toDateString(), 'closes_on' => $p->closes_on->toDateString(), 'status' => $p->status()];
    }

    /** GET /me/reviews — (siswa) daftar guru yang bisa dinilai pada periode yang sedang dibuka. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->student($request);
        $p = $this->openPeriod();
        if (! $p) {
            return response()->json(['data' => ['open' => false]]);
        }

        $classId = $this->classroomOf($user, $p);
        $questions = TeacherReviewQuestion::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'text']);
        $rows = $classId ? $this->targets($p->semester_id)->where('classroom_id', $classId) : collect();

        $done = DB::table('teacher_review_submissions')->where('period_id', $p->id)->where('student_id', $user->student_id)
            ->get()->mapWithKeys(fn ($s): array => [$s->subject_id.'|'.$s->teacher_id => true]);
        $teachers = Teacher::query()->whereIn('id', $rows->pluck('teacher_id')->unique())->get()->keyBy('id');
        $subjects = DB::table('subjects')->whereIn('id', $rows->pluck('subject_id')->unique())->pluck('name', 'id');

        $list = $rows->unique(fn ($r) => $r->subject_id.'|'.$r->teacher_id)->map(fn ($r): array => [
            'subject_id' => (int) $r->subject_id, 'subject' => $subjects[$r->subject_id] ?? '-',
            'teacher_id' => $r->teacher_id, 'teacher' => $teachers[$r->teacher_id]?->full_name ?? '-',
            'done' => isset($done[$r->subject_id.'|'.$r->teacher_id]),
        ])->sortBy('subject')->values();

        return response()->json(['data' => ['open' => true, 'period' => $this->periodInfo($p), 'questions' => $questions, 'teachers' => $list]]);
    }

    /** POST /me/reviews — (siswa) kirim satu ulasan guru. */
    public function store(Request $request): JsonResponse
    {
        $user = $this->student($request);
        $p = $this->openPeriod();
        abort_unless($p, 422, 'Pengisian ulasan sedang ditutup.');

        $in = $request->validate([
            'subject_id' => ['required', 'integer'],
            'teacher_id' => ['required', 'uuid'],
            'answers' => ['required', 'array', 'min:1'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.stars' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $classId = $this->classroomOf($user, $p);
        abort_unless($classId && $this->targets($p->semester_id)->contains(fn ($r) => (int) $r->classroom_id === (int) $classId && (int) $r->subject_id === (int) $in['subject_id'] && $r->teacher_id === $in['teacher_id']), 422, 'Guru ini bukan pengajar kelas Anda.');

        $qIds = TeacherReviewQuestion::query()->where('is_active', true)->pluck('id')->all();
        $given = collect($in['answers'])->pluck('stars', 'question_id');
        abort_unless($qIds !== [] && count(array_diff($qIds, $given->keys()->map(fn ($k) => (int) $k)->all())) === 0, 422, 'Semua pertanyaan harus dijawab.');

        $comment = filled($in['comment'] ?? null) ? trim(strip_tags((string) $in['comment'])) : null;

        try {
            DB::transaction(function () use ($user, $p, $classId, $in, $qIds, $given, $comment): void {
                DB::table('teacher_review_submissions')->insert(['period_id' => $p->id, 'student_id' => $user->student_id, 'classroom_id' => $classId, 'subject_id' => $in['subject_id'], 'teacher_id' => $in['teacher_id']]);

                $rid = Uuid::uuid4()->toString();
                DB::table('teacher_reviews')->insert(['id' => $rid, 'period_id' => $p->id, 'classroom_id' => $classId, 'subject_id' => $in['subject_id'], 'teacher_id' => $in['teacher_id'], 'comment' => $comment]);
                DB::table('teacher_review_answers')->insert(collect($qIds)->shuffle()->map(fn ($qid): array => ['review_id' => $rid, 'question_id' => $qid, 'stars' => (int) $given[$qid]])->all());
            });
        } catch (QueryException $e) {
            abort(409, 'Anda sudah menilai guru ini.');
        }

        return response()->json(['message' => 'Terima kasih, ulasan terkirim.'], 201);
    }

    /** Daftar periode (terbaru dulu) untuk pilihan di halaman hasil. */
    private function periods(): array
    {
        return TeacherReviewPeriod::query()->orderByDesc('id')->get()->map(fn (TeacherReviewPeriod $p): array => $this->periodInfo($p))->all();
    }

    private function pickPeriod(Request $request): ?TeacherReviewPeriod
    {
        $id = (int) $request->query('period_id');

        return $id ? TeacherReviewPeriod::query()->find($id) : TeacherReviewPeriod::query()->orderByDesc('id')->first();
    }

    /** Hasil satu guru pada satu periode. */
    private function detail(TeacherReviewPeriod $p, string $teacherId): array
    {
        $min = $this->min();
        $rev = DB::table('teacher_reviews')->where('period_id', $p->id)->where('teacher_id', $teacherId)->get(['id', 'classroom_id', 'subject_id', 'comment']);
        $n = $rev->count();
        $teacher = Teacher::query()->find($teacherId);
        $base = ['teacher' => ['id' => $teacherId, 'name' => $teacher?->full_name ?? '-'], 'period' => $this->periodInfo($p), 'n' => $n, 'min' => $min, 'enough' => $n >= $min];

        if ($n < $min) {
            return $base + ['avg' => null, 'dist' => null, 'questions' => [], 'groups' => [], 'comments' => []];
        }

        $ans = DB::table('teacher_review_answers')->whereIn('review_id', $rev->pluck('id'))->get();
        $qs = TeacherReviewQuestion::query()->whereIn('id', $ans->pluck('question_id')->unique())->orderBy('sort')->orderBy('id')->get(['id', 'text']);
        $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($ans as $a) {
            $dist[(int) $a->stars]++;
        }

        $byRev = $ans->groupBy('review_id')->map(fn (Collection $g): float => (float) $g->avg('stars'));
        $classes = DB::table('classrooms')->whereIn('id', $rev->pluck('classroom_id')->unique())->pluck('name', 'id');
        $subjects = DB::table('subjects')->whereIn('id', $rev->pluck('subject_id')->unique())->pluck('name', 'id');

        $groups = $rev->groupBy(fn ($r): string => $r->classroom_id.'|'.$r->subject_id)->map(function (Collection $g) use ($byRev, $classes, $subjects, $min): array {
            $first = $g->first();

            return ['class' => $classes[$first->classroom_id] ?? '-', 'subject' => $subjects[$first->subject_id] ?? '-', 'n' => $g->count(),
                'avg' => $g->count() >= $min ? round((float) $g->avg(fn ($r): float => $byRev[$r->id] ?? 0), 2) : null];
        })->sortBy('class')->values()->all();

        return $base + [
            'avg' => round((float) $ans->avg('stars'), 2),
            'dist' => $dist,
            'questions' => $qs->map(fn ($q): array => ['id' => $q->id, 'text' => $q->text, 'avg' => round((float) $ans->where('question_id', $q->id)->avg('stars'), 2)])->all(),
            'groups' => $groups,
            'comments' => $rev->pluck('comment')->filter()->shuffle()->values()->all(),
        ];
    }

    /** GET /me/reviews/mine?period_id= — (guru) hasil dirinya sendiri; baru terbuka setelah periode ditutup. */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        $p = $this->pickPeriod($request);
        if (! $p) {
            return response()->json(['data' => ['periods' => [], 'result' => null]]);
        }
        if ($p->status() !== 'closed') {
            return response()->json(['data' => ['periods' => $this->periods(), 'result' => null, 'locked' => true, 'period' => $this->periodInfo($p)]]);
        }

        return response()->json(['data' => ['periods' => $this->periods(), 'result' => $this->detail($p, $user->teacher_id)]]);
    }

    /** GET /me/reviews/overview?period_id= — (hak akses reviews.view) rekap semua guru. */
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && Rbac::can($user, 'reviews.view'), 403, 'Tidak punya hak akses.');

        $p = $this->pickPeriod($request);
        if (! $p) {
            return response()->json(['data' => ['periods' => [], 'rows' => []]]);
        }

        $min = $this->min();
        $year = Semester::query()->find($p->semester_id)?->academic_year_id;
        $size = DB::table('student_enrollments')->where('academic_year_id', $year)->select('classroom_id', DB::raw('count(*) as c'))->groupBy('classroom_id')->pluck('c', 'classroom_id');

        $expected = [];
        foreach ($this->targets($p->semester_id) as $t) {
            $expected[$t->teacher_id] = ($expected[$t->teacher_id] ?? 0) + (int) ($size[$t->classroom_id] ?? 0);
        }

        $stat = DB::table('teacher_reviews as r')->join('teacher_review_answers as a', 'a.review_id', '=', 'r.id')->where('r.period_id', $p->id)
            ->select('r.teacher_id', DB::raw('count(distinct r.id) as n'), DB::raw('avg(a.stars) as avg'))->groupBy('r.teacher_id')->get()->keyBy('teacher_id');

        $names = Teacher::query()->whereIn('id', array_keys($expected))->get()->keyBy('id');
        $rows = collect($expected)->map(function (int $exp, string $tid) use ($stat, $names, $min): array {
            $n = (int) ($stat[$tid]->n ?? 0);

            return ['teacher_id' => $tid, 'teacher' => $names[$tid]?->full_name ?? '-', 'n' => $n, 'expected' => $exp,
                'avg' => $n >= $min ? round((float) $stat[$tid]->avg, 2) : null];
        })->sortBy(fn (array $r): string => Str::lower($r['teacher']))->values()->all();

        $done = DB::table('teacher_review_submissions')->where('period_id', $p->id)->count();

        return response()->json(['data' => ['periods' => $this->periods(), 'period' => $this->periodInfo($p), 'min' => $min, 'done' => $done, 'expected' => array_sum($expected), 'rows' => $rows]]);
    }

    /** GET /me/reviews/teacher/{id}?period_id= — (hak akses reviews.view) rincian satu guru. */
    public function teacher(Request $request, string $id): JsonResponse
    {
        $user = $request->user('api');
        abort_unless($user && Rbac::can($user, 'reviews.view'), 403, 'Tidak punya hak akses.');
        abort_unless(Str::isUuid($id), 404);

        $p = $this->pickPeriod($request);
        abort_unless($p, 404, 'Periode tidak ditemukan.');

        return response()->json(['data' => $this->detail($p, $id)]);
    }
}
