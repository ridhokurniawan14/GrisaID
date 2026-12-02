<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Support\AbsenceStreakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Peringatan alpa berturut-turut. Wali kelas melihat kelasnya; guru berperan BK (config grisa.bk_role) melihat semua kelas.
 */
class AlertController extends Controller
{
    /** @return array{0: object, 1: ?list<int>} [user, id kelas yang boleh dilihat; null = semua] */
    private function scope(Request $request): array
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        if (method_exists($user, 'hasRole') && $user->hasRole((string) config('grisa.bk_role', 'guru_bk'))) {
            return [$user, null];
        }

        $year = AcademicYear::query()->where('is_active', true)->first();
        $ids = $year ? DB::table('homeroom_assignments as h')->join('classrooms as c', 'c.id', '=', 'h.classroom_id')
            ->where('h.teacher_id', $user->teacher_id)->where('c.academic_year_id', $year->id)->pluck('c.id')->all() : [];

        return [$user, $ids];
    }

    private function base(?array $classIds)
    {
        return DB::table('absence_alerts as a')->join('students as s', 's.id', '=', 'a.student_id')
            ->leftJoin('classrooms as c', 'c.id', '=', 'a.classroom_id')->whereNull('s.deleted_at')
            ->when($classIds !== null, fn ($q) => $q->whereIn('a.classroom_id', $classIds ?: [0]));
    }

    /** GET /me/alerts — belum ditindaklanjuti + yang selesai 14 hari terakhir (terbaru dulu, maks. 100). */
    public function index(Request $request): JsonResponse
    {
        [, $ids] = $this->scope($request);

        $rows = $this->base($ids)
            ->where(fn ($q) => $q->whereNull('a.handled_at')->orWhere('a.handled_at', '>=', now()->subDays(14)))
            ->where(fn ($q) => $q->whereNull('a.handled_at')->where('a.to_date', '>=', now()->subDays(30)->toDateString())->orWhereNotNull('a.handled_at'))
            ->orderByRaw('a.handled_at is not null')->orderByDesc('a.to_date')->limit(100)
            ->get(['a.id', 's.uuid', 's.full_name', 's.nisn', 'c.name as class', 'a.from_date', 'a.to_date', 'a.streak_days', 'a.ongoing', 'a.handled_at', 'a.note']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => $r->id, 'student' => ['uuid' => $r->uuid, 'name' => $r->full_name, 'nisn' => $r->nisn], 'class' => $r->class,
            'from' => substr((string) $r->from_date, 0, 10), 'to' => substr((string) $r->to_date, 0, 10), 'days' => (int) $r->streak_days,
            'ongoing' => (bool) $r->ongoing, 'handled' => $r->handled_at !== null, 'note' => $r->note,
        ])->all(), 'meta' => ['threshold' => AbsenceStreakService::threshold()]]);
    }

    /** POST /me/alerts/{id}/handle {note?} — tandai sudah ditindaklanjuti. */
    public function handle(Request $request, int $id): JsonResponse
    {
        [$user, $ids] = $this->scope($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $alert = $this->base($ids)->where('a.id', $id)->first(['a.id']);
        abort_unless($alert, 404);

        DB::table('absence_alerts')->where('id', $id)->update(['handled_at' => now(), 'handled_by' => $user->id, 'note' => $data['note'] ?? null, 'updated_at' => now()]);

        return response()->json(['message' => 'Ditandai sudah ditindaklanjuti.']);
    }
}
