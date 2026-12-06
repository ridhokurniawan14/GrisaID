<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\JournalAbsence;
use App\Models\Semester;
use App\Models\TeachingJournal;
use App\Support\JournalBlocks;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Jurnal mengajar guru: diisi per pertemuan (blok jam berturut-turut) menurut jadwal; mencatat materi dan siswa tidak hadir. */
class JournalController extends Controller
{
    private function teacher(Request $request): object
    {
        $user = $request->user('api');
        abort_unless($user && $user->account_type === 'teacher' && $user->teacher_id, 403);

        return $user;
    }

    /** Tanggal yang boleh diisi: hari ini sampai N hari ke belakang (bawaan 7), tidak boleh di depan. */
    private function date(?string $raw): Carbon
    {
        $today = now('Asia/Jakarta')->startOfDay();
        $d = $raw && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? Carbon::parse($raw, 'Asia/Jakarta')->startOfDay() : $today;

        abort_if($d->gt($today), 422, 'Tanggal tidak boleh di masa depan.');
        abort_if($d->lt($today->copy()->subDays((int) config('grisa.journal_backfill_days', 7))), 422, 'Tanggal terlalu lama untuk diisi.');

        return $d;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function blocks(Semester $sem, string $teacherId, Carbon $date): Collection
    {
        return JournalBlocks::forDay($sem, $date, $teacherId);
    }

    /** @return Collection<int, object> siswa kelas pada tahun ajaran aktif */
    private function roster(int $classroomId): Collection
    {
        $year = AcademicYear::query()->where('is_active', true)->first();

        return $year ? DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.academic_year_id', $year->id)->where('e.classroom_id', $classroomId)->whereNull('s.deleted_at')
            ->orderBy('s.full_name')->get(['s.id', 's.uuid', 's.full_name', 's.nisn']) : collect();
    }

    /** GET /me/journal?date= — pertemuan hari itu + status jurnal + daftar siswa tiap kelas. */
    public function today(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $date = $this->date($request->query('date'));
        $sem = Semester::current();
        $ds = $date->toDateString();

        $out = ['date' => $ds, 'holiday' => null, 'blocks' => [], 'rosters' => [], 'min_date' => now('Asia/Jakarta')->subDays((int) config('grisa.journal_backfill_days', 7))->toDateString()];

        $hol = AcademicEvent::query()->where('is_holiday', true)->whereDate('start_date', '<=', $ds)->whereDate('end_date', '>=', $ds)->first();
        $out['holiday'] = $hol?->title;

        if (! $sem || $hol) {
            return response()->json(['data' => $out]);
        }

        $blocks = $this->blocks($sem, $user->teacher_id, $date);
        $journals = TeachingJournal::query()->with('absences.student:id,uuid')->where(['date' => $ds, 'teacher_id' => $user->teacher_id])->get()
            ->keyBy(fn(TeachingJournal $j): string => $j->classroom_id . '-' . $j->jam_from);

        // status sakit/izin yang sudah dicatat wali kelas pada hari itu (usulan awal)
        $gate = DB::table('gate_attendances')->where('date', $ds)->whereIn('status', ['sakit', 'izin', 'alpa'])->pluck('status', 'student_id');

        foreach ($blocks->pluck('classroom_id')->unique() as $cid) {
            $out['rosters'][$cid] = $this->roster((int) $cid)->map(fn($s) => ['uuid' => $s->uuid, 'name' => $s->full_name, 'nisn' => $s->nisn, 'gate' => $gate[$s->id] ?? null])->values()->all();
        }

        $out['blocks'] = $blocks->map(function (array $b) use ($journals): array {
            $j = $journals->get($b['classroom_id'] . '-' . $b['jam_from']);

            return $b + ['journal' => $j ? [
                'id' => $j->id,
                'topic' => $j->topic,
                'notes' => $j->notes,
                'absences' => $j->absences->map(fn($a) => ['uuid' => $a->student?->uuid, 'status' => $a->status, 'note' => $a->note])->all(),
            ] : null];
        })->all();

        return response()->json(['data' => $out]);
    }

    /** POST /me/journal */
    public function store(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'classroom_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'jam_from' => ['required', 'integer', 'min:1'],
            'topic' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'absences' => ['array', 'max:80'],
            'absences.*.uuid' => ['required', 'string'],
            'absences.*.status' => ['required', 'in:sakit,izin,alpa'],
            'absences.*.note' => ['nullable', 'string', 'max:200'],
        ]);

        $date = $this->date($data['date']);
        $sem = Semester::current();
        abort_unless($sem, 422, 'Semester belum diatur.');
        abort_if(AcademicEvent::query()->where('is_holiday', true)->whereDate('start_date', '<=', $date->toDateString())->whereDate('end_date', '>=', $date->toDateString())->exists(), 422, 'Hari itu libur.');

        $block = $this->blocks($sem, $user->teacher_id, $date)->first(fn(array $b): bool => $b['classroom_id'] === (int) $data['classroom_id'] && $b['jam_from'] === (int) $data['jam_from'] && $b['subject_id'] === (int) $data['subject_id']);
        abort_unless($block, 422, 'Pertemuan ini tidak ada di jadwal Anda pada tanggal tersebut.');

        $roster = $this->roster($block['classroom_id'])->keyBy('uuid');
        $absences = collect($data['absences'] ?? [])->unique('uuid')->filter(fn(array $a): bool => $roster->has($a['uuid']))->values();

        $journal = DB::transaction(function () use ($data, $date, $sem, $user, $block, $roster, $absences): TeachingJournal {
            $j = TeachingJournal::query()->updateOrCreate(
                ['date' => $date->toDateString(), 'teacher_id' => $user->teacher_id, 'classroom_id' => $block['classroom_id'], 'jam_from' => $block['jam_from']],
                [
                    'semester_id' => $sem->id,
                    'subject_id' => $block['subject_id'],
                    'jam_to' => $block['jam_to'],
                    'start_time' => $block['start'],
                    'end_time' => $block['end'],
                    'topic' => trim($data['topic']),
                    'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null
                ],
            );

            JournalAbsence::query()->where('journal_id', $j->id)->delete();
            foreach ($absences as $a) {
                JournalAbsence::query()->create(['journal_id' => $j->id, 'student_id' => $roster[$a['uuid']]->id, 'status' => $a['status'], 'note' => filled($a['note'] ?? null) ? trim($a['note']) : null]);
            }

            return $j;
        });

        return response()->json(['message' => 'Jurnal tersimpan.', 'id' => $journal->id]);
    }

    /** GET /me/journal/history — 40 jurnal terakhir milik guru. */
    public function history(Request $request): JsonResponse
    {
        $user = $this->teacher($request);

        $rows = TeachingJournal::query()->with(['classroom', 'subject'])->withCount('absences')->where('teacher_id', $user->teacher_id)
            ->orderByDesc('date')->orderBy('jam_from')->limit(40)->get();

        return response()->json(['data' => $rows->map(fn(TeachingJournal $j) => [
            'id' => $j->id,
            'date' => $j->date->toDateString(),
            'class' => $j->classroom?->name,
            'subject' => $j->subject?->name,
            'jam' => $j->jam_from === $j->jam_to ? (string) $j->jam_from : $j->jam_from . '–' . $j->jam_to,
            'topic' => $j->topic,
            'absent' => $j->absences_count,
        ])->all()]);
    }
}
