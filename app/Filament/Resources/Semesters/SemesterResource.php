<?php

namespace App\Filament\Resources\Semesters;

use App\Filament\Resources\Semesters\Pages\ManageSemesters;
use App\Models\AcademicYear;
use App\Models\Semester;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Semester per tahun ajaran beserta hitungan hari efektif (hari sekolah dikurangi libur kalender akademik). */
class SemesterResource extends Resource
{
    protected static ?string $model = Semester::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    public static function getModelLabel(): string
    {
        return 'Semester';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Semester';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 7;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('academic_year_id')->label('Tahun ajaran')->required()->live()
                ->options(fn (): array => AcademicYear::query()->orderByDesc('start_date')->pluck('name', 'id')->all())
                ->default(fn () => AcademicYear::query()->where('is_active', true)->value('id')),
            Select::make('name')->label('Semester')->required()->options(['Ganjil' => 'Ganjil', 'Genap' => 'Genap'])
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('academic_year_id', $get('academic_year_id')))
                ->validationMessages(['unique' => 'Semester ini sudah ada di tahun ajaran tersebut.']),
            DatePicker::make('start_date')->label('Mulai')->required()->live()
                ->rules([fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
                    $y = AcademicYear::query()->find($get('academic_year_id'));
                    if ($y && $y->start_date && $value && Carbon::parse($value)->lt(Carbon::parse($y->start_date))) {
                        $fail('Sebelum tahun ajaran dimulai ('.Carbon::parse($y->start_date)->format('d M Y').').');
                    }
                }]),
            DatePicker::make('end_date')->label('Selesai')->required()->afterOrEqual('start_date')
                ->rules([fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
                    $y = AcademicYear::query()->find($get('academic_year_id'));
                    if ($y && $y->end_date && $value && Carbon::parse($value)->gt(Carbon::parse($y->end_date))) {
                        $fail('Setelah tahun ajaran berakhir ('.Carbon::parse($y->end_date)->format('d M Y').').');
                    }
                }]),
            Toggle::make('is_active')->label('Semester berjalan')->helperText('Hanya satu semester yang aktif; yang lain otomatis nonaktif.')->inline(false),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academicYear.name')->label('Tahun ajaran')->sortable(),
                TextColumn::make('name')->label('Semester')->weight('bold'),
                TextColumn::make('start_date')->label('Mulai')->date('d M Y')->sortable(),
                TextColumn::make('end_date')->label('Selesai')->date('d M Y'),
                TextColumn::make('effective')->label('Hari efektif')->state(fn (Semester $s): string => $s->effectiveDays().' hari')
                    ->description(fn (Semester $s): string => $s->is_active ? 'Berlalu '.$s->effectiveDaysElapsed().' hari' : ''),
                IconColumn::make('is_active')->label('Berjalan')->boolean(),
            ])
            ->defaultSort('start_date', 'desc')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSemesters::route('/')];
    }
}
