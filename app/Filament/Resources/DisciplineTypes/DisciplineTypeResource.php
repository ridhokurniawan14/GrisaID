<?php

namespace App\Filament\Resources\DisciplineTypes;

use App\Filament\Resources\DisciplineTypes\Pages\ManageDisciplineTypes;
use App\Models\DisciplineType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Daftar jenis pelanggaran/prestasi beserta poinnya. */
class DisciplineTypeResource extends Resource
{
    protected static ?string $model = DisciplineType::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    public static function getModelLabel(): string
    {
        return 'Jenis poin';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Jenis Poin';
    }

    public static function getNavigationLabel(): string
    {
        return 'Jenis Poin';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 61;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(120)->columnSpanFull(),
            Select::make('kind')->label('Jenis')->options(['pelanggaran' => 'Pelanggaran (menambah poin)', 'prestasi' => 'Prestasi (mengurangi poin)'])->default('pelanggaran')->required()->native(false),
            TextInput::make('points')->label('Poin')->numeric()->minValue(1)->maxValue(1000)->required(),
            Toggle::make('is_active')->label('Tampil di formulir')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->wrap(),
                TextColumn::make('kind')->label('Jenis')->badge()->formatStateUsing(fn(string $state): string => $state === 'prestasi' ? 'Prestasi' : 'Pelanggaran')->color(fn(string $state): string => $state === 'prestasi' ? 'success' : 'danger'),
                TextColumn::make('points')->label('Poin')->alignEnd(),
                ToggleColumn::make('is_active')->label('Dipakai'),
                TextColumn::make('used')->label('Dipakai (kali)')->alignEnd()->getStateUsing(fn(DisciplineType $r): int => DB::table('discipline_records')->where('type_id', $r->id)->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn(DisciplineType $r): bool => ! DB::table('discipline_records')->where('type_id', $r->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDisciplineTypes::route('/')];
    }
}
