<?php

namespace App\Filament\Resources\TeachingAssignments;

use App\Filament\Resources\TeachingAssignments\Pages\ManageTeachingAssignments;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Beban mengajar semester berjalan: kelas + mapel + guru + jam per minggu. Masukan untuk Pembuat Jadwal. */
class TeachingAssignmentResource extends Resource
{
    protected static ?string $model = TeachingAssignment::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    public static function getModelLabel(): string
    {
        return 'Beban mengajar';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Beban Mengajar';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 11;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('semester_id', Semester::current()?->id ?? 0)->with(['classroom', 'subject', 'teacher']);
    }

    public static function form(Schema $schema): Schema
    {
        $sem = Semester::current();

        return $schema->components([
            Select::make('classroom_id')->label('Kelas')->required()->searchable()
                ->options(fn (): array => Classroom::query()->where('academic_year_id', $sem?->academic_year_id)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('subject_id')->label('Mata pelajaran')->required()->searchable()
                ->options(fn (): array => Subject::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->rules([fn (Get $get, $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($get, $record, $sem): void {
                    $dup = TeachingAssignment::query()->where(['semester_id' => $sem?->id, 'classroom_id' => $get('classroom_id'), 'subject_id' => $value])
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists();
                    if ($dup) {
                        $fail('Mapel ini sudah ada untuk kelas tersebut. Edit barisnya saja.');
                    }
                }]),
            Select::make('teacher_id')->label('Guru')->required()->searchable()
                ->options(fn (): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t) => [$t->id => $t->full_name])->all()),
            TextInput::make('hours')->label('Jam per minggu')->numeric()->required()->minValue(1)->maxValue(20)->live(onBlur: true),
            TextInput::make('blocks')->label('Pola blok (opsional)')->maxLength(20)->placeholder('2+2')
                ->helperText('Cara memecah jam, mis. 4 jam → 2+2. Kosong = otomatis.')
                ->rules([fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
                    if (! filled($value)) {
                        return;
                    }
                    if (! preg_match('/^\d+(\+\d+)*$/', (string) $value) || array_sum(explode('+', (string) $value)) !== (int) $get('hours')) {
                        $fail('Jumlah pola harus sama dengan jam per minggu (mis. 2+2 untuk 4 jam).');
                    }
                }]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('classroom.name')->label('Kelas')->sortable()->searchable(),
                TextColumn::make('subject.name')->label('Mapel')->searchable()->wrap(),
                TextColumn::make('teacher.full_name')->label('Guru')->wrap()->searchable(query: fn (Builder $q, string $s) => $q->whereHas('teacher', fn ($t) => $t->where('name', 'ilike', "%{$s}%"))),
                TextColumn::make('hours')->label('Jam')->sortable(),
                TextColumn::make('blocks')->label('Pola')->placeholder('otomatis'),
            ])
            ->filters([
                SelectFilter::make('classroom_id')->label('Kelas')->options(fn (): array => Classroom::query()->where('academic_year_id', Semester::current()?->academic_year_id)->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('teacher_id')->label('Guru')->searchable()->options(fn (): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn (Teacher $t) => [$t->id => $t->full_name])->all()),
            ])
            ->defaultSort('classroom_id')
            ->paginated([25, 50, 100])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTeachingAssignments::route('/')];
    }
}
