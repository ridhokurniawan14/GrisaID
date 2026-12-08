<?php

namespace App\Filament\Pages;

use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\JournalRecap;
use App\Support\JournalRecapPdf;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Rekap sakit/izin/alpa siswa dari jurnal guru (per kelas / mapel / guru), semester berjalan. */
class JournalRecapPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserMinus;
    protected static ?string $title = 'Rekap Ketidakhadiran Mapel';
    protected static ?string $navigationLabel = 'Rekap Ketidakhadiran Mapel';
    protected static ?string $slug = 'rekap-ketidakhadiran-mapel';
    protected string $view = 'filament.pages.journal-recap';

    #[Url]
    public ?string $teacherId = null;

    #[Url]
    public ?string $classroomId = null;

    #[Url]
    public ?string $subjectId = null;

    #[Url]
    public bool $merge = false;

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 17;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')->label('Unduh PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function () {
                    $sem = Semester::current();
                    if (! $sem || (! filled($this->teacherId) && ! filled($this->classroomId))) {
                        Notification::make()->warning()->title('Pilih kelas atau guru dulu')->send();

                        return null;
                    }

                    $groups = JournalRecap::build($sem, $this->teacherId ?: null, $this->classroomId ? (int) $this->classroomId : null, $this->subjectId ? (int) $this->subjectId : null, $this->merge);
                    if ($groups === []) {
                        Notification::make()->warning()->title('Belum ada jurnal pada pilihan ini')->send();

                        return null;
                    }

                    $bin = JournalRecapPdf::make($groups, (string) $sem->name);

                    return response()->streamDownload(fn () => print($bin), 'rekap-ketidakhadiran-mapel.pdf', ['Content-Type' => 'application/pdf']);
                }),
        ];
    }

    protected function getViewData(): array
    {
        $sem = Semester::current();
        $filtered = filled($this->teacherId) || filled($this->classroomId);

        return [
            'semester' => $sem,
            'filtered' => $filtered,
            'groups' => $sem && $filtered ? JournalRecap::build($sem, $this->teacherId ?: null, $this->classroomId ? (int) $this->classroomId : null, $this->subjectId ? (int) $this->subjectId : null, $this->merge) : [],
            'teachers' => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t): array => [$t->id => $t->full_name])->all(),
            'classes' => Classroom::query()->where('academic_year_id', $sem?->academic_year_id)->orderBy('name')->pluck('name', 'id')->all(),
            'subjects' => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }
}
