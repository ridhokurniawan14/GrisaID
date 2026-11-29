<?php

namespace App\Filament\Resources\GateOfficers;

use App\Filament\Resources\GateOfficers\Pages\CreateGateOfficer;
use App\Filament\Resources\GateOfficers\Pages\EditGateOfficer;
use App\Filament\Resources\GateOfficers\Pages\ListGateOfficers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

/** Akun petugas gerbang: hanya bisa memindai absen di GrisaKAD, TIDAK bisa membuka panel admin. */
class GateOfficerResource extends Resource
{
    protected static ?string $model = User::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;
    protected static string|UnitEnum|null $navigationGroup = 'Kehadiran';
    protected static ?string $navigationLabel = 'Petugas Gerbang';
    protected static ?string $modelLabel = 'petugas gerbang';
    protected static ?string $pluralModelLabel = 'Petugas Gerbang';
    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('account_type', 'gate');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama petugas')->required()->maxLength(150),
            TextInput::make('email')->label('Email (untuk login)')->email()->required()->maxLength(255)
                ->unique(ignoreRecord: true)->helperText('Dipakai untuk login di GrisaKAD. Boleh email sekolah/pribadi.'),
            TextInput::make('password')->label('Password awal')->password()->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->minLength(8)->dehydrated(fn ($state): bool => filled($state))
                ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                ->helperText('Petugas wajib menggantinya saat login pertama. Saat mengedit: kosongkan bila tidak diubah; diisi = reset password.')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->weight('bold'),
                TextColumn::make('email')->label('Email login')->searchable(),
                IconColumn::make('must_change_password')->label('Belum ganti password')->boolean(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGateOfficers::route('/'),
            'create' => CreateGateOfficer::route('/create'),
            'edit' => EditGateOfficer::route('/{record}/edit'),
        ];
    }
}
