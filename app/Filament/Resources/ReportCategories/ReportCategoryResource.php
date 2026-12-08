<?php

namespace App\Filament\Resources\ReportCategories;

use App\Filament\Resources\ReportCategories\Pages\ManageReportCategories;
use App\Models\ReportCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Kategori laporan siswa/guru (perundungan, dll.). */
class ReportCategoryResource extends Resource
{
    protected static ?string $model = ReportCategory::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    public static function getModelLabel(): string
    {
        return 'Kategori';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Kategori Laporan';
    }

    public static function getNavigationLabel(): string
    {
        return 'Kategori Laporan';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 60;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama kategori')->required()->maxLength(80)->columnSpanFull(),
            Toggle::make('is_active')->label('Tampil di formulir laporan')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->label('Kategori')->searchable(),
                ToggleColumn::make('is_active')->label('Dipakai'),
                TextColumn::make('reports')->label('Jumlah laporan')->alignEnd()
                    ->getStateUsing(fn (ReportCategory $r): int => DB::table('incident_reports')->where('category_id', $r->id)->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (ReportCategory $r): bool => ! DB::table('incident_reports')->where('category_id', $r->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReportCategories::route('/')];
    }
}
