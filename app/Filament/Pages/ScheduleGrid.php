<?php

namespace App\Filament\Pages;

use App\Models\BellPattern;
use App\Models\BellPeriod;
use App\Models\Classroom;
use App\Models\ScheduleEntry;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Teacher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL as UrlFacade;
use Livewire\Attributes\Url;

/** Jadwal pelajaran semester berjalan: per kelas (bisa diubah) atau per guru (lihat saja, beserta beban jam). */
class ScheduleGrid extends Page implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;
    protected static ?string $title = 'Jadwal Pelajaran';
    protected static ?string $slug = 'jadwal-pelajaran';
    protected string $view = 'filament.pages.schedule-grid';

    #[Url]
    public string $mode = 'kelas';

    #[Url]
    public ?int $classroomId = null;

    #[Url]
    public ?string $teacherId = null;

    /** Ganti mode: kosongkan pilihan guru agar nilai kelas (angka) tak terbawa sebagai id guru (uuid). */
    public function updatedMode(): void
    {
        $this->mode = $this->mode === 'guru' ? 'guru' : 'kelas';
        $this->teacherId = null;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 10;
    }

    /** @return Collection<int, Classroom> */
    private function classrooms(): Collection
    {
        $year = $this->semester()?->academic_year_id;

        return Classroom::query()->when($year, fn($q) => $q->where('academic_year_id', $year))->orderBy('name')->get(['id', 'name']);
    }

    private function semester(): ?Semester
    {
        return Semester::current();
    }

    /** Jam pelajaran (bukan istirahat) pada hari ISO tertentu, urut waktu. @return Collection<int, BellPeriod> */
    private function lessons(int $day): Collection
    {
        $pattern = BellPattern::query()->with('periods')->get()->first(fn(BellPattern $p): bool => in_array($day, array_map('intval', $p->days ?? []), true));

        return $pattern ? $pattern->periods->where('is_break', false)->values() : collect();
    }

    protected function getViewData(): array
    {
        $sem = $this->semester();
        $classes = $this->classrooms();
        if ($this->teacherId !== null && ! \Illuminate\Support\Str::isUuid($this->teacherId)) {
            $this->teacherId = null;
        }
        $this->classroomId = $this->classroomId && $classes->contains('id', $this->classroomId) ? $this->classroomId : $classes->first()?->id;

        $days = [];
        foreach (array_map('intval', (array) config('grisa.school_days', [1, 2, 3, 4, 5])) as $iso) {
            $days[$iso] = ['label' => BellPattern::DAYS[$iso] ?? (string) $iso, 'lessons' => $this->lessons($iso)];
        }

        $entries = collect();
        if ($sem && ($this->mode === 'guru' ? $this->teacherId : $this->classroomId)) {
            $entries = ScheduleEntry::query()->with(['subject', 'teacher', 'classroom'])->where('semester_id', $sem->id)
                ->when($this->mode === 'guru', fn($q) => $q->where('teacher_id', $this->teacherId), fn($q) => $q->where('classroom_id', $this->classroomId))
                ->get()->groupBy(fn(ScheduleEntry $e): string => $e->day . '-' . $e->bell_period_id);
        }

        return [
            'semester' => $sem,
            'classrooms' => $classes,
            'teachers' => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn(Teacher $t) => [$t->id => $t->full_name]),
            'days' => $days,
            'rows' => max(1, (int) collect($days)->map(fn(array $d) => $d['lessons']->count())->max()),
            'entries' => $entries,
            'hours' => $this->mode === 'guru' ? $entries->count() : null,
        ];
    }

    private function printUrl(string $type, ?array $ids = null): string
    {
        $q = ['type' => $type, 'semester' => $this->semester()?->id];
        if ($ids) {
            $q['ids'] = implode(',', $ids);
        }

        return UrlFacade::temporarySignedRoute('jadwal.cetak', now()->addHour(), $q);
    }

    protected function getHeaderActions(): array
    {
        $has = fn(): bool => (bool) $this->semester();

        return [
            Action::make('printOne')->label(fn(): string => $this->mode === 'guru' ? 'Cetak guru ini' : 'Cetak kelas ini')->icon('heroicon-o-printer')->color('gray')
                ->visible(fn(): bool => $has() && ($this->mode === 'guru' ? (bool) $this->teacherId : (bool) $this->classroomId))
                ->url(fn(): string => $this->printUrl($this->mode === 'guru' ? 'guru' : 'kelas', [$this->mode === 'guru' ? $this->teacherId : $this->classroomId]), shouldOpenInNewTab: true),
            Action::make('printAll')->label(fn(): string => $this->mode === 'guru' ? 'Cetak semua guru' : 'Cetak semua kelas')->icon('heroicon-o-printer')
                ->visible($has)
                ->url(fn(): string => $this->printUrl($this->mode === 'guru' ? 'guru' : 'kelas'), shouldOpenInNewTab: true),
        ];
    }

    public function cellAction(): Action
    {
        return Action::make('cell')
            ->modalHeading(fn(array $arguments): string => 'Atur jam · ' . (BellPattern::DAYS[(int) ($arguments['day'] ?? 0)] ?? '') . ' · ' . ($this->period($arguments)?->label ?? ''))
            ->modalDescription(fn(array $arguments): string => ($p = $this->period($arguments)) ? substr((string) $p->start_time, 0, 5) . ' – ' . substr((string) $p->end_time, 0, 5) : '')
            ->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->schema([
                Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()
                    ->options(fn(): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Hidden::make('slot_day'),
                Hidden::make('slot_period'),
                Select::make('teacher_id')->label('Guru')->required()->searchable()
                    ->helperText('Guru yang bertanda "sibuk" sudah mengajar di kelas lain pada jam ini.')
                    ->options(function (Get $get): array {
                        $busy = ScheduleEntry::query()->with('classroom')->where('semester_id', $this->semester()?->id)
                            ->where('day', (int) $get('slot_day'))->where('bell_period_id', (int) $get('slot_period'))
                            ->where('classroom_id', '!=', $this->classroomId)->get()->groupBy('teacher_id');

                        return Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(function (Teacher $t) use ($busy): array {
                            $b = $busy->get($t->id);

                            return [$t->id => $t->full_name . ($b ? ' — sibuk di ' . $b->map(fn(ScheduleEntry $e) => $e->classroom?->name)->implode(', ') : '')];
                        })->all();
                    }),
                Select::make('span')->label('Jumlah jam berturut-turut')->required()->default(1)->options([1 => '1 jam', 2 => '2 jam', 3 => '3 jam', 4 => '4 jam']),
            ])
            ->fillForm(function (array $arguments): array {
                $e = $this->existing($arguments);

                $slot = ['slot_day' => (int) ($arguments['day'] ?? 0), 'slot_period' => (int) ($arguments['period'] ?? 0)];

                return $e ? $slot + ['subject_id' => $e->subject_id, 'teacher_id' => $e->teacher_id, 'span' => 1] : $slot + ['span' => 1];
            })
            ->action(fn(array $data, array $arguments) => $this->saveCell($data, $arguments));
    }

    /** Mode per guru: guru sudah tetap; pilih mapel lalu kelas (mapel yang boleh digabung: sampai 2 kelas sekaligus). */
    public function cellGuruAction(): Action
    {
        return Action::make('cellGuru')
            ->modalHeading(fn(array $arguments): string => 'Atur jam guru · ' . (BellPattern::DAYS[(int) ($arguments['day'] ?? 0)] ?? '') . ' · ' . ($this->period($arguments)?->label ?? ''))
            ->modalDescription(fn(array $arguments): string => ($p = $this->period($arguments)) ? substr((string) $p->start_time, 0, 5) . ' – ' . substr((string) $p->end_time, 0, 5) : '')
            ->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->schema([
                Hidden::make('edit_id'),
                Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()->live()
                    ->options(fn(): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('classroom_ids')->label('Kelas')->required()->searchable()->multiple()->maxItems(2)
                    ->helperText(fn(Get $get): ?string => (! $get('edit_id') && $get('subject_id') && Subject::query()->whereKey((int) $get('subject_id'))->value('allow_parallel')) ? 'Mapel ini boleh digabung: pilih sampai 2 kelas.' : 'Mapel ini hanya untuk 1 kelas pada satu jam.')
                    ->rules([fn(Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
                        $max = (! $get('edit_id') && $get('subject_id') && Subject::query()->whereKey((int) $get('subject_id'))->value('allow_parallel')) ? 2 : 1;

                        if (count((array) $value) > $max) {
                            $fail($max === 2 ? 'Maksimal 2 kelas.' : 'Mapel ini tidak boleh digabung. Aktifkan "Boleh digabung 2 kelas" di menu Mata Pelajaran, atau pilih 1 kelas.');
                        }
                    }])
                    ->options(fn(): array => $this->classrooms()->pluck('name', 'id')->all()),
                Select::make('span')->label('Jumlah jam berturut-turut')->required()->default(1)->options([1 => '1 jam', 2 => '2 jam', 3 => '3 jam', 4 => '4 jam']),
            ])
            ->fillForm(function (array $arguments): array {
                $e = ! empty($arguments['id']) ? ScheduleEntry::query()->where('semester_id', $this->semester()?->id)->where('teacher_id', $this->teacherId)->find((int) $arguments['id']) : null;

                return $e ? ['edit_id' => $e->id, 'classroom_ids' => [$e->classroom_id], 'subject_id' => $e->subject_id, 'span' => 1] : ['edit_id' => null, 'span' => 1, 'classroom_ids' => []];
            })
            ->action(function (array $data, array $arguments): void {
                foreach (array_map('intval', (array) $data['classroom_ids']) as $cid) {
                    $this->saveCell($data + ['teacher_id' => $this->teacherId], $arguments, $cid, true);
                }
            });
    }

    public function clearAction(): Action
    {
        return Action::make('clear')->requiresConfirmation()->color('danger')->modalHeading('Kosongkan jam ini?')->modalSubmitActionLabel('Ya, kosongkan')
            ->action(function (array $arguments): void {
                ScheduleEntry::query()->whereKey((int) ($arguments['id'] ?? 0))->where('semester_id', $this->semester()?->id)->delete();
                Notification::make()->title('Jam dikosongkan')->success()->send();
            });
    }

    private function period(array $arguments): ?BellPeriod
    {
        return BellPeriod::query()->find((int) ($arguments['period'] ?? 0));
    }

    private function existing(array $arguments): ?ScheduleEntry
    {
        return ScheduleEntry::query()->where('semester_id', $this->semester()?->id)->where('classroom_id', $this->classroomId)
            ->where('day', (int) ($arguments['day'] ?? 0))->where('bell_period_id', (int) ($arguments['period'] ?? 0))->first();
    }

    private function saveCell(array $data, array $arguments, ?int $classroomId = null, bool $byTeacher = false): void
    {
        $sem = $this->semester();
        $day = (int) ($arguments['day'] ?? 0);
        $fail = fn(string $msg) => Notification::make()->danger()->title('Tidak disimpan')->body(new \Illuminate\Support\HtmlString(nl2br(e($msg))))->persistent()->send();
        $classroomId ??= $this->classroomId;
        $replaceId = $byTeacher ? (int) ($arguments['id'] ?? 0) : 0;

        if ($byTeacher && ! Str::isUuid((string) ($data['teacher_id'] ?? ''))) {
            $fail('Pilih guru dulu.');

            return;
        }

        if (! $sem || ! $classroomId) {
            $fail('Belum ada semester berjalan atau kelas.');

            return;
        }

        $subjectParallel = (bool) Subject::query()->whereKey((int) $data['subject_id'])->value('allow_parallel');
        $lessons = $this->lessons($day);
        $idx = $lessons->search(fn(BellPeriod $p): bool => $p->id === (int) ($arguments['period'] ?? 0));
        $targets = $idx === false ? collect() : $lessons->slice($idx, (int) $data['span'])->values();

        if ($targets->count() < (int) $data['span']) {
            $fail('Jam pelajaran pada hari itu tidak cukup untuk ' . $data['span'] . ' jam berturut-turut.');

            return;
        }

        $newClass = (string) (Classroom::query()->whereKey($classroomId)->value('name') ?? '?');
        $newSubject = (string) (Subject::query()->whereKey((int) $data['subject_id'])->value('name') ?? '?');
        $newTeacher = (string) (Teacher::query()->find($data['teacher_id'])?->full_name ?? '?');
        $dayName = BellPattern::DAYS[$day] ?? (string) $day;
        $when = fn(BellPeriod $p): string => $dayName . ' · ' . $p->label . ' (' . substr((string) $p->start_time, 0, 5) . '–' . substr((string) $p->end_time, 0, 5) . ')';
        $who = fn(ScheduleEntry $e): string => ($e->teacher?->full_name ?? '?') . ' — ' . ($e->subject?->name ?? '?') . ' (kelas ' . ($e->classroom?->name ?? '?') . ')';
        $want = "Yang ingin dimasukkan: {$newTeacher} — {$newSubject} (kelas {$newClass}).";

        foreach ($targets as $i => $p) {
            $mine = ScheduleEntry::query()->with(['teacher', 'subject', 'classroom'])->where(['semester_id' => $sem->id, 'classroom_id' => $classroomId, 'day' => $day, 'bell_period_id' => $p->id])->first();

            if ($byTeacher && $mine && $mine->id !== $replaceId && $mine->teacher_id !== $data['teacher_id']) {
                $fail("Kelas {$newClass} pada {$when($p)} sudah diisi: {$who($mine)}.\n{$want}\nKosongkan jam itu dulu (tombol × di jadwal) atau pilih jam lain.");

                return;
            }

            if (! $byTeacher && $i > 0 && $mine && ($mine->subject_id !== (int) $data['subject_id'] || $mine->teacher_id !== $data['teacher_id'])) {
                $fail("Kelas {$newClass} pada {$when($p)} sudah diisi: {$who($mine)}.\n{$want}\nKosongkan jam itu dulu atau kurangi jumlah jam berturut-turut.");

                return;
            }

            $clashes = ScheduleEntry::query()->with('classroom')->where(['semester_id' => $sem->id, 'day' => $day, 'bell_period_id' => $p->id, 'teacher_id' => $data['teacher_id']])
                ->where('classroom_id', '!=', $classroomId)->when($replaceId, fn($q) => $q->whereKeyNot($replaceId))->get();

            if ($clashes->isNotEmpty()) {
                // Mapel yang boleh digabung (mis. PJOK): guru yang sama boleh mengajar 2 kelas bersamaan, mapelnya harus sama.
                $joinable = $subjectParallel && $clashes->count() < 2 && $clashes->every(fn(ScheduleEntry $c): bool => $c->subject_id === (int) $data['subject_id']);

                if (! $joinable) {
                    $clashes->load(['teacher', 'subject', 'classroom']);
                    $hint = $subjectParallel
                        ? 'Mapel yang digabung harus sama dan maksimal 2 kelas bersamaan.'
                        : 'Pilih jam lain, atau aktifkan "Boleh digabung 2 kelas" di menu Mata Pelajaran bila memang mapel ini digabung.';
                    $fail("{$newTeacher} sudah mengajar pada {$when($p)}: " . $clashes->map($who)->implode('; ') . ".\n{$want}\n{$hint}");

                    return;
                }
            }
        }

        DB::transaction(function () use ($targets, $sem, $day, $data, $classroomId, $replaceId): void {
            if ($replaceId) {
                ScheduleEntry::query()->whereKey($replaceId)->where('semester_id', $sem->id)->delete();
            }

            foreach ($targets as $p) {
                ScheduleEntry::query()->updateOrCreate(
                    ['semester_id' => $sem->id, 'classroom_id' => $classroomId, 'day' => $day, 'bell_period_id' => $p->id],
                    ['subject_id' => $data['subject_id'], 'teacher_id' => $data['teacher_id']],
                );
            }
        });

        Notification::make()->success()->title('Jadwal disimpan')->send();
    }
}
