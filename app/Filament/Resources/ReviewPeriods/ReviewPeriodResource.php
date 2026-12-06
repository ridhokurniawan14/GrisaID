<?php

namespace App\Filament\Resources\ReviewPeriods;

use App\Filament\Resources\ReviewPeriods\Pages\ManageReviewPeriods;
use App\Models\Semester;
use App\Models\TeacherReviewPeriod;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Periode pengisian ulasan guru: dibuka & ditutup pada tanggal tertentu. */
class ReviewPeriodResource extends Resource
{
    protected static ?string $model = TeacherReviewPeriod::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function getModelLabel(): string
    {
        return 'Periode';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Periode Ulasan Guru';
    }

    public static function getNavigationLabel(): string
    {
        return 'Periode Ulasan Guru';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 31;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Nama periode')->required()->maxLength(120)->placeholder('Ulasan Guru Semester Ganjil 2026/2027')->columnSpanFull(),
            Select::make('semester_id')->label('Semester')->required()->searchable()
                ->default(fn () => Semester::current()?->id)
                ->options(fn (): array => Semester::query()->with('academicYear')->orderByDesc('id')->get()->mapWithKeys(fn (Semester $s): array => [$s->id => trim(($s->academicYear?->name ?? '').' · '.$s->name, ' ·')])->all())
                ->helperText('Guru yang dinilai diambil dari jadwal dan beban mengajar semester ini.'),
            DatePicker::make('opens_on')->label('Dibuka tanggal')->required()->native(false),
            DatePicker::make('closes_on')->label('Ditutup tanggal')->required()->native(false)->afterOrEqual('opens_on')
                ->helperText('Hasil untuk guru baru terbuka setelah tanggal ini lewat.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Periode')->wrap()->searchable(),
                TextColumn::make('opens_on')->label('Dibuka')->date('d M Y'),
                TextColumn::make('closes_on')->label('Ditutup')->date('d M Y'),
                TextColumn::make('state')->label('Status')->badge()
                    ->getStateUsing(fn (TeacherReviewPeriod $r): string => match ($r->status()) { 'soon' => 'Belum dibuka', 'open' => 'Sedang dibuka', default => 'Selesai' })
                    ->color(fn (string $state): string => match ($state) { 'Sedang dibuka' => 'success', 'Selesai' => 'gray', default => 'warning' }),
                TextColumn::make('filled')->label('Ulasan masuk')->alignEnd()
                    ->getStateUsing(fn (TeacherReviewPeriod $r): int => DB::table('teacher_review_submissions')->where('period_id', $r->id)->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (TeacherReviewPeriod $r): bool => ! DB::table('teacher_review_submissions')->where('period_id', $r->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReviewPeriods::route('/')];
    }
}
