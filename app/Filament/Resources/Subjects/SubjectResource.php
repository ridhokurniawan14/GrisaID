<?php

namespace App\Filament\Resources\Subjects;

use App\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Models\Subject;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;

class SubjectResource extends Resource
{
    protected static ?string $model = Subject::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    public static function getModelLabel(): string
    {
        return 'Mata pelajaran';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Mata Pelajaran';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 9;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama mata pelajaran')->required()->maxLength(120)->unique(ignoreRecord: true)->columnSpanFull(),
            TextInput::make('short_name')->label('Singkatan')->maxLength(30)->helperText('Tampil di kotak jadwal, mis. B. Indonesia'),
            TextInput::make('code')->label('Kode (opsional)')->maxLength(20)->unique(ignoreRecord: true),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            Toggle::make('allow_parallel')->label('Boleh digabung 2 kelas')->inline(false)->helperText('Satu guru boleh mengajar mapel ini di 2 kelas pada jam yang sama (mis. PJOK).'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Mata pelajaran')->searchable()->sortable()->wrap(),
                TextColumn::make('short_name')->label('Singkatan'),
                TextColumn::make('code')->label('Kode'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('allow_parallel')->label('Gabung 2 kelas')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->failureNotification(fn () => Notification::make()->danger()->title('Tidak bisa dihapus')->body('Mapel ini sudah dipakai di jadwal. Nonaktifkan saja.')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSubjects::route('/')];
    }
}
