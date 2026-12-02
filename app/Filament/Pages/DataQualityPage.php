<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Support\DataQuality;
use App\Support\DataQualityExport;
use App\Enums\GuardianRelation;
use App\Http\Controllers\Api\V1\ContactsController;
use App\Models\Student;
use App\Models\StudentGuardian;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Support\Facades\DB;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Menu "Kualitas Data" (Data Master): ringkasan kelengkapan data siswa aktif + daftar siswa per masalah + unduh CSV. */
class DataQualityPage extends Page implements HasActions, HasSchemas
{
    use WithPagination;
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;
    protected static ?string $title = 'Kualitas Data';
    protected static ?string $slug = 'kualitas-data';
    protected string $view = 'filament.pages.data-quality';

    #[Url]
    public string $check = 'nisn_kosong';

    public string $search = '';

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
    }

    /** Lencana menu: jumlah siswa yang masih punya masalah "penting" (disimpan 10 menit). */
    public static function getNavigationBadge(): ?string
    {
        $n = Cache::remember('dq.badge', 600, fn () => DataQuality::summary()['issues']);

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function updatedCheck(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function listQuery()
    {
        $term = trim($this->search);

        return DataQuality::query($this->check)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'ilike', "%{$term}%")->orWhere('nisn', 'like', "%{$term}%")))
            ->with(['guardians', 'currentEnrollment.classroom'])
            ->orderBy('full_name');
    }

    protected function getViewData(): array
    {
        $checks = DataQuality::checks();

        if (! isset($checks[$this->check])) {
            $this->check = 'nisn_kosong';
        }

        $summary = DataQuality::summary();
        Cache::put('dq.badge', $summary['issues'], 600);

        return [
            'summary' => $summary,
            'checks' => $checks,
            'students' => $this->listQuery()->paginate(25),
            'editUrl' => fn ($s) => StudentResource::getUrl('edit', ['record' => $s]),
        ];
    }

    // ---- Modal "Lengkapi": hanya kolom yang kosong/janggal pada siswa itu yang ditampilkan ----

    private function studentFor(array $arguments): ?Student
    {
        return isset($arguments['student']) ? Student::query()->with('guardians')->find((int) $arguments['student']) : null;
    }

    private function guardian(Student $s, string $relation): ?StudentGuardian
    {
        return $s->guardians->first(fn ($g) => ($g->relation instanceof \BackedEnum ? $g->relation->value : (string) $g->relation) === $relation);
    }

    public function fixAction(): Action
    {
        return Action::make('fix')
            ->modalHeading(fn (array $arguments): string => 'Lengkapi data · '.($this->studentFor($arguments)?->full_name ?? ''))
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Simpan')
            ->schema(fn (array $arguments): array => ($s = $this->studentFor($arguments)) ? $this->fixSchema($s) : [])
            ->fillForm(fn (array $arguments): array => ($s = $this->studentFor($arguments)) ? [
                'nisn' => $s->nisn, 'nis' => $s->nis, 'birth_date' => $s->birth_date?->format('Y-m-d'), 'birth_place' => $s->birth_place, 'address' => $s->address, 'phone' => $s->phone,
                'father_name' => $this->guardian($s, 'ayah')?->name, 'mother_name' => $this->guardian($s, 'ibu')?->name,
            ] : [])
            ->action(function (array $data, array $arguments): void {
                if ($s = $this->studentFor($arguments)) {
                    $this->saveFix($s, $data);
                }
            });
    }

    /** @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field> */
    private function fixSchema(Student $s): array
    {
        $keys = DataQuality::missingKeys($s);
        $f = [];
        $phoneRule = fn () => function (string $attribute, $value, \Closure $fail): void {
            if (filled($value) && ContactsController::normalize((string) $value) === null) {
                $fail('Nomor tidak valid. Contoh: 081234567890');
            }
        };

        if (array_intersect($keys, ['nisn', 'nisn_format'])) {
            $f[] = TextInput::make('nisn')->label('NISN')->required()->regex('/^\d{10}$/')->validationMessages(['regex' => 'NISN harus 10 angka.'])->unique('students', 'nisn', $s)->inputMode('numeric')->maxLength(10);
        }
        if (in_array('nis', $keys, true)) {
            $f[] = TextInput::make('nis')->label('NIPD (NIS)')->required()->maxLength(30)->unique('students', 'nis', $s);
        }
        if (array_intersect($keys, ['birth_date', 'birth_date_odd'])) {
            $f[] = DatePicker::make('birth_date')->label('Tanggal lahir')->required()->minDate(now()->subYears(30))->maxDate(now()->subYears(10))
                ->validationMessages(['min_date' => 'Usia siswa tidak wajar (terlalu tua).', 'max_date' => 'Usia siswa tidak wajar (terlalu muda).']);
        }
        if (in_array('birth_place', $keys, true)) {
            $f[] = TextInput::make('birth_place')->label('Tempat lahir')->required()->maxLength(100);
        }
        if (in_array('address', $keys, true)) {
            $f[] = Textarea::make('address')->label('Alamat')->required()->rows(2)->maxLength(500);
        }
        if (in_array('parents', $keys, true)) {
            $f[] = TextInput::make('father_name')->label('Nama ayah')->required(fn (Get $get): bool => blank($get('mother_name')))->maxLength(150);
            $f[] = TextInput::make('mother_name')->label('Nama ibu')->required(fn (Get $get): bool => blank($get('father_name')))->maxLength(150);
        }
        if (in_array('wa', $keys, true)) {
            $hasWali = $this->guardian($s, 'wali') !== null;
            $f[] = TextInput::make('father_wa')->label('No. WA ayah')->tel()->maxLength(20)->required(fn (Get $get): bool => blank($get('mother_wa')) && ! ($hasWali && filled($get('wali_wa'))))->rule($phoneRule());
            $f[] = TextInput::make('mother_wa')->label('No. WA ibu')->tel()->maxLength(20)->required(fn (Get $get): bool => blank($get('father_wa')) && ! ($hasWali && filled($get('wali_wa'))))->rule($phoneRule());
            if ($hasWali) {
                $f[] = TextInput::make('wali_wa')->label('No. WA wali')->tel()->maxLength(20)->rule($phoneRule());
            }
        }
        if (in_array('phone', $keys, true)) {
            $f[] = TextInput::make('phone')->label('No. HP siswa')->tel()->required()->maxLength(20)->rule($phoneRule());
        }

        return $f;
    }

    private function saveFix(Student $s, array $data): void
    {
        $norm = fn ($v): ?string => filled($v) ? ContactsController::normalize((string) $v) : null;

        DB::transaction(function () use ($s, $data, $norm): void {
            $fill = collect($data)->only(['nisn', 'nis', 'birth_date', 'birth_place', 'address', 'phone'])->filter(fn ($v) => filled($v))->all();
            if (isset($fill['phone'])) {
                $fill['phone'] = $norm($fill['phone']);
            }
            if ($fill !== []) {
                $s->fill($fill)->save();
            }

            foreach (['ayah' => ['father_name', 'father_wa'], 'ibu' => ['mother_name', 'mother_wa'], 'wali' => [null, 'wali_wa']] as $relation => [$nameKey, $waKey]) {
                $name = $nameKey ? trim((string) ($data[$nameKey] ?? '')) : '';
                $wa = $norm($data[$waKey] ?? null);

                if ($name === '' && $wa === null) {
                    continue;
                }

                $g = StudentGuardian::query()->where('student_id', $s->id)->where('relation', $relation)->first();

                if (! $g) {
                    $g = new StudentGuardian();
                    $g->forceFill(['student_id' => $s->id, 'relation' => GuardianRelation::from($relation)]);
                }

                if ($name !== '') {
                    $g->name = $name;
                }

                if ($wa !== null) {
                    $g->whatsapp = $wa;
                    $hasPrimary = StudentGuardian::query()->where('student_id', $s->id)->where('is_primary_contact', true)->when($g->exists, fn ($q) => $q->where('id', '!=', $g->id))->exists();
                    if (! $hasPrimary) {
                        $g->is_primary_contact = true;
                    }
                }

                $g->save();
            }
        });

        Cache::forget('dq.badge');
        Notification::make()->title('Data '.$s->full_name.' disimpan')->success()->send();
    }

    /** Excel daftar siswa pada pemeriksaan yang sedang dibuka (ikut pencarian). */
    public function download()
    {
        return DataQualityExport::check($this->listQuery(), DataQuality::checks()[$this->check]['label'] ?? 'Kualitas data');
    }

    /** Paket untuk operator Dapodik: lembar "Siap Dapodik" (data lengkap) + "Perlu dilengkapi". */
    public function exportDapodik()
    {
        return DataQualityExport::dapodik();
    }
}
