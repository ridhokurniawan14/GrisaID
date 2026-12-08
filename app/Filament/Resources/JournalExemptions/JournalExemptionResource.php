<?php

namespace App\Filament\Resources\JournalExemptions;

use App\Filament\Resources\JournalExemptions\Pages\ManageJournalExemptions;
use App\Models\Classroom;
use App\Models\JournalExemption;
use App\Models\Semester;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Kelas yang tidak wajib mengisi jurnal pada periode tertentu (mis. PKL kelas XII). */
class JournalExemptionResource extends Resource
{
    protected static ?string $model = JournalExemption::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    public static function getModelLabel(): string
    {
        return 'Pengecualian jurnal';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Pengecualian Jurnal';
    }

    public static function getNavigationLabel(): string
    {
        return 'Pengecualian Jurnal';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 16;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('semester_id', Semester::current()?->id ?? 0)->with('classroom');
    }

    private static function classOptions(): array
    {
        return Classroom::query()->where('academic_year_id', Semester::current()?->academic_year_id)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('all_xii')->label('Semua kelas XII')->live()->visibleOn('create')->columnSpanFull()
                ->helperText('Otomatis memilih semua kelas yang namanya diawali "XII".'),
            Select::make('classroom_ids')->label('Kelas')->multiple()->searchable()->visibleOn('create')->columnSpanFull()
                ->options(fn (): array => self::classOptions())
                ->required(fn (Get $get): bool => ! $get('all_xii'))
                ->helperText('Boleh pilih beberapa kelas sekaligus.'),
            Select::make('classroom_id')->label('Kelas')->required()->searchable()->visibleOn('edit')
                ->options(fn (): array => self::classOptions()),
            DatePicker::make('from_date')->label('Mulai tanggal')->native(false)->helperText('Kosongkan = sejak awal semester.'),
            DatePicker::make('to_date')->label('Sampai tanggal')->native(false)->afterOrEqual('from_date')->helperText('Kosongkan = sampai akhir semester.'),
            TextInput::make('reason')->label('Alasan')->required()->default('PKL')->maxLength(80),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('classroom_id')
            ->columns([
                TextColumn::make('classroom.name')->label('Kelas')->sortable()->searchable(),
                TextColumn::make('from_date')->label('Mulai')->date('d M Y')->placeholder('Awal semester'),
                TextColumn::make('to_date')->label('Sampai')->date('d M Y')->placeholder('Akhir semester'),
                TextColumn::make('reason')->label('Alasan')->badge(),
            ])
            ->filters([SelectFilter::make('classroom_id')->label('Kelas')->options(fn (): array => self::classOptions())])
            ->paginated([25, 50, 100])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournalExemptions::route('/')];
    }
}
