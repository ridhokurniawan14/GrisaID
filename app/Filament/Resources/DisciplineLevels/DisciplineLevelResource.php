<?php

namespace App\Filament\Resources\DisciplineLevels;

use App\Filament\Resources\DisciplineLevels\Pages\ManageDisciplineLevels;
use App\Models\DisciplineLevel;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/** Tingkat SP / DO dan batas poinnya. Sistem memberi saran; BK yang menerbitkan surat. */
class DisciplineLevelResource extends Resource
{
    protected static ?string $model = DisciplineLevel::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    public static function getModelLabel(): string
    {
        return 'Tingkat';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Tingkat SP';
    }

    public static function getNavigationLabel(): string
    {
        return 'Tingkat SP';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Akademik';
    }

    public static function getNavigationSort(): ?int
    {
        return 62;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama tingkat')->required()->maxLength(40)->placeholder('SP 1')->helperText('Dipakai di aplikasi dan nomor surat.'),
            TextInput::make('min_points')->label('Batas poin')->numeric()->minValue(1)->maxValue(10000)->required()->helperText('Siswa dengan poin sama atau lebih dari ini dianjurkan menerima surat.'),
            TextInput::make('letter_title')->label('Judul surat')->required()->maxLength(120)->columnSpanFull()->placeholder('Surat Peringatan I'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('min_points')
            ->columns([
                TextColumn::make('name')->label('Tingkat')->weight('bold'),
                TextColumn::make('min_points')->label('Batas poin')->alignEnd(),
                TextColumn::make('letter_title')->label('Judul surat')->wrap(),
                TextColumn::make('letters')->label('Surat terbit')->alignEnd()->getStateUsing(fn (DisciplineLevel $r): int => DB::table('discipline_letters')->where('level_id', $r->id)->count()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (DisciplineLevel $r): bool => ! DB::table('discipline_letters')->where('level_id', $r->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDisciplineLevels::route('/')];
    }
}
