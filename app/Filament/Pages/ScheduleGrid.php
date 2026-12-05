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
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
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

        return Classroom::query()->when($year, fn ($q) => $q->where('academic_year_id', $year))->orderBy('name')->get(['id', 'name']);
    }

    private function semester(): ?Semester
    {
        return Semester::current();
    }

    /** Jam pelajaran (bukan istirahat) pada hari ISO tertentu, urut waktu. @return Collection<int, BellPeriod> */
    private function lessons(int $day): Collection
    {
        $pattern = BellPattern::query()->with('periods')->get()->first(fn (BellPattern $p): bool => in_array($day, array_map('intval', $p->days ?? []), true));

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
                ->when($this->mode === 'guru', fn ($q) => $q->where('teacher_id', $this->teacherId), fn ($q) => $q->where('classroom_id', $this->classroomId))
                ->get()->keyBy(fn (ScheduleEntry $e): string => $e->day.'-'.$e->bell_period_id);
        }

        return [
            'semester' => $sem,
            'classrooms' => $classes,
            'teachers' => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t) => [$t->id => $t->full_name]),
            'days' => $days,
            'rows' => max(1, (int) collect($days)->map(fn (array $d) => $d['lessons']->count())->max()),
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
        $has = fn (): bool => (bool) $this->semester();

        return [
            Action::make('printOne')->label(fn (): string => $this->mode === 'guru' ? 'Cetak guru ini' : 'Cetak kelas ini')->icon('heroicon-o-printer')->color('gray')
                ->visible(fn (): bool => $has() && ($this->mode === 'guru' ? (bool) $this->teacherId : (bool) $this->classroomId))
                ->url(fn (): string => $this->printUrl($this->mode === 'guru' ? 'guru' : 'kelas', [$this->mode === 'guru' ? $this->teacherId : $this->classroomId]), shouldOpenInNewTab: true),
            Action::make('printAll')->label(fn (): string => $this->mode === 'guru' ? 'Cetak semua guru' : 'Cetak semua kelas')->icon('heroicon-o-printer')
                ->visible($has)
                ->url(fn (): string => $this->printUrl($this->mode === 'guru' ? 'guru' : 'kelas'), shouldOpenInNewTab: true),
        ];
    }

    public function cellAction(): Action
    {
        return Action::make('cell')
            ->modalHeading(fn (array $arguments): string => 'Atur jam · '.(BellPattern::DAYS[(int) ($arguments['day'] ?? 0)] ?? '').' · '.($this->period($arguments)?->label ?? ''))
            ->modalDescription(fn (array $arguments): string => ($p = $this->period($arguments)) ? substr((string) $p->start_time, 0, 5).' – '.substr((string) $p->end_time, 0, 5) : '')
            ->modalWidth('md')->modalSubmitActionLabel('Simpan')
            ->schema([
                Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()
                    ->options(fn (): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('teacher_id')->label('Guru')->required()->searchable()
                    ->options(fn (): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t) => [$t->id => $t->full_name])->all()),
                Select::make('span')->label('Jumlah jam berturut-turut')->required()->default(1)->options([1 => '1 jam', 2 => '2 jam', 3 => '3 jam', 4 => '4 jam']),
            ])
            ->fillForm(function (array $arguments): array {
                $e = $this->existing($arguments);

                return $e ? ['subject_id' => $e->subject_id, 'teacher_id' => $e->teacher_id, 'span' => 1] : ['span' => 1];
            })
            ->action(fn (array $data, array $arguments) => $this->saveCell($data, $arguments));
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

    private function saveCell(array $data, array $arguments): void
    {
        $sem = $this->semester();
        $day = (int) ($arguments['day'] ?? 0);
        $fail = fn (string $msg) => Notification::make()->danger()->title('Tidak disimpan')->body($msg)->send();

        if (! $sem || ! $this->classroomId) {
            $fail('Belum ada semester berjalan atau kelas.');

            return;
        }

        $lessons = $this->lessons($day);
        $idx = $lessons->search(fn (BellPeriod $p): bool => $p->id === (int) ($arguments['period'] ?? 0));
        $targets = $idx === false ? collect() : $lessons->slice($idx, (int) $data['span'])->values();

        if ($targets->count() < (int) $data['span']) {
            $fail('Jam pelajaran pada hari itu tidak cukup untuk '.$data['span'].' jam berturut-turut.');

            return;
        }

        foreach ($targets as $i => $p) {
            $mine = ScheduleEntry::query()->where(['semester_id' => $sem->id, 'classroom_id' => $this->classroomId, 'day' => $day, 'bell_period_id' => $p->id])->first();

            if ($i > 0 && $mine && ($mine->subject_id !== (int) $data['subject_id'] || $mine->teacher_id !== $data['teacher_id'])) {
                $fail("{$p->label} sudah terisi pelajaran lain. Kosongkan dulu.");

                return;
            }

            $clash = ScheduleEntry::query()->with('classroom')->where(['semester_id' => $sem->id, 'day' => $day, 'bell_period_id' => $p->id, 'teacher_id' => $data['teacher_id']])
                ->where('classroom_id', '!=', $this->classroomId)->first();

            if ($clash) {
                $fail('Guru sudah mengajar di kelas '.($clash->classroom?->name ?? '?')." pada {$p->label}.");

                return;
            }
        }

        DB::transaction(function () use ($targets, $sem, $day, $data): void {
            foreach ($targets as $p) {
                ScheduleEntry::query()->updateOrCreate(
                    ['semester_id' => $sem->id, 'classroom_id' => $this->classroomId, 'day' => $day, 'bell_period_id' => $p->id],
                    ['subject_id' => $data['subject_id'], 'teacher_id' => $data['teacher_id']],
                );
            }
        });

        Notification::make()->success()->title('Jadwal disimpan')->send();
    }
}
