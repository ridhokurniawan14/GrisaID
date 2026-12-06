<?php

namespace App\Filament\Resources\AcademicEvents;

use App\Filament\Resources\AcademicEvents\Pages\ManageAcademicEvents;
use App\Models\AcademicEvent;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;

/** Kalender akademik: libur, ujian, kegiatan. Agenda "hari tidak efektif" tidak dihitung dalam rekap absensi. */
class AcademicEventResource extends Resource
{
    protected static ?string $model = AcademicEvent::class;
    protected static ?string $recordTitleAttribute = 'title';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function getModelLabel(): string
    {
        return 'Agenda';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Kalender Akademik';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 6;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Nama agenda')->required()->maxLength(150)->columnSpanFull(),
            Select::make('type')->label('Jenis')
                ->options(fn(): array => collect(AcademicEvent::TYPES)->map(fn(array $t): string => $t['label'])->all())
                ->required()->live()
                ->afterStateUpdated(fn($state, Set $set) => $set('is_holiday', AcademicEvent::TYPES[$state]['holiday'] ?? false)),
            Toggle::make('is_holiday')->label('Hari tidak efektif')->helperText('Absensi tidak dihitung pada tanggal ini (tidak ada alpa).')->inline(false),
            DatePicker::make('start_date')->label('Mulai')->required()->live()
                ->afterStateUpdated(fn($state, Get $get, Set $set) => $get('end_date') ?: $set('end_date', $state)),
            DatePicker::make('end_date')->label('Sampai')->required()->afterOrEqual('start_date')
                ->helperText('Sama dengan tanggal mulai bila hanya satu hari.')
                ->rules([fn(Get $get, $record): \Closure => function (string $attribute, $value, \Closure $fail) use ($get, $record): void {
                    if (! $get('start_date') || ! $value || ! $get('type')) {
                        return;
                    }

                    $c = AcademicEvent::conflict((string) $get('start_date'), (string) $value, (string) $get('type'), (bool) $get('is_holiday'), $record?->id);
                    if ($c) {
                        $fail("Bertabrakan dengan \"{$c->title}\" ({$c->start_date->format('d M Y')} – {$c->end_date->format('d M Y')}).");
                    }
                }]),
            Textarea::make('description')->label('Keterangan')->rows(2)->maxLength(500)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Agenda')->searchable()->wrap(),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->formatStateUsing(fn(string $state): string => AcademicEvent::TYPES[$state]['label'] ?? $state),
                TextColumn::make('start_date')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('end_date')->label('Sampai')->date('d M Y')->sortable(),
                IconColumn::make('is_holiday')->label('Tidak efektif')->boolean(),
            ])
            ->filters([
                Filter::make('academic_year')->label('Tahun ajaran')
                    ->schema([
                        Select::make('year_id')->label('Tahun ajaran')->placeholder('Semua tahun ajaran')
                            ->options(fn(): array => \App\Models\AcademicYear::query()->orderByDesc('start_date')->pluck('name', 'id')->all()),
                    ])
                    ->default(['year_id' => \App\Models\AcademicYear::query()->where('is_active', true)->value('id')])
                    ->query(function (\Illuminate\Database\Eloquent\Builder $q, array $data): \Illuminate\Database\Eloquent\Builder {
                        $y = filled($data['year_id'] ?? null) ? \App\Models\AcademicYear::query()->find($data['year_id']) : null;

                        return $y ? $q->whereDate('start_date', '<=', $y->end_date)->whereDate('end_date', '>=', $y->start_date) : $q;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $y = filled($data['year_id'] ?? null) ? \App\Models\AcademicYear::query()->find($data['year_id']) : null;

                        return $y ? 'Tahun ajaran ' . $y->name : null;
                    }),
            ])
            ->defaultSort('start_date', 'asc')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAcademicEvents::route('/')];
    }
}
