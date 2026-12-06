<?php

namespace App\Filament\Resources\Journals;

use App\Filament\Resources\Journals\Pages\ManageTeachingJournals;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\TeachingJournal;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Daftar jurnal mengajar yang diisi guru lewat GrisaKAD (hanya-baca; admin boleh menghapus). */
class TeachingJournalResource extends Resource
{
    protected static ?string $model = TeachingJournal::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    public static function getModelLabel(): string
    {
        return 'Jurnal guru';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Jurnal Guru';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 14;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['teacher', 'classroom', 'subject', 'absences.student']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('jam')->label('Jam')->state(fn(TeachingJournal $r): string => $r->jam_from === $r->jam_to ? (string) $r->jam_from : $r->jam_from . '–' . $r->jam_to),
                TextColumn::make('classroom.name')->label('Kelas')->sortable(),
                TextColumn::make('subject.name')->label('Mapel')->wrap(),
                TextColumn::make('teacher.full_name')->label('Guru')->wrap(),
                TextColumn::make('topic')->label('Materi')->wrap()->limit(80)->tooltip(fn(TeachingJournal $r): string => (string) $r->topic),
                TextColumn::make('absent')->label('Tidak hadir')->wrap()
                    ->state(fn(TeachingJournal $r): string => $r->absences->map(fn($a) => ($a->student?->full_name ?? '?') . ' (' . strtoupper(substr($a->status, 0, 1)) . ')')->implode(', ') ?: '—'),
            ])
            ->filters([
                Filter::make('period')->label('Tanggal')
                    ->schema([DatePicker::make('from')->label('Dari'), DatePicker::make('to')->label('Sampai')])
                    ->query(fn(Builder $query, array $data): Builder => $query->when($data['from'] ?? null, fn($q, $v) => $q->whereDate('date', '>=', $v))->when($data['to'] ?? null, fn($q, $v) => $q->whereDate('date', '<=', $v))),
                SelectFilter::make('teacher_id')->label('Guru')->searchable()
                    ->options(fn(): array => Teacher::query()->where('status', 'aktif')->orderBy('name')->get()->mapWithKeys(fn(Teacher $t) => [$t->id => $t->full_name])->all()),
                SelectFilter::make('classroom_id')->label('Kelas')
                    ->options(fn(): array => Classroom::query()->where('academic_year_id', Semester::current()?->academic_year_id)->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->defaultSort('date', 'desc')
            ->paginated([25, 50, 100])
            ->recordActions([DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTeachingJournals::route('/')];
    }
}
