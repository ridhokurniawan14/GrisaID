<?php

namespace App\Filament\Resources\Announcements;

use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Models\Announcement;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;
    protected static string|UnitEnum|null $navigationGroup = 'Informasi';
    protected static ?string $navigationLabel = 'Pengumuman';
    protected static ?string $modelLabel = 'pengumuman';
    protected static ?string $pluralModelLabel = 'Pengumuman';
    protected static ?int $navigationSort = 1;

    public const AUDIENCE = ['all' => 'Semua', 'students' => 'Semua siswa', 'teachers' => 'Semua guru', 'class' => 'Kelas tertentu'];

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    private static function classOptions(): array
    {
        try {
            return DB::table('classrooms as c')->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
                ->where('y.is_active', true)->orderBy('c.name')->pluck('c.name', 'c.id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Judul')->required()->maxLength(150)->columnSpanFull(),
            Textarea::make('body')->label('Isi pengumuman')->required()->rows(7)->maxLength(5000)->columnSpanFull()
                ->helperText('Teks biasa; baris baru dipertahankan.'),
            Select::make('audience')->label('Ditujukan untuk')->options(self::AUDIENCE)->default('all')->required()->live(),
            Select::make('classroom_ids')->label('Kelas')->multiple()->searchable()->options(fn () => self::classOptions())
                ->visible(fn (Get $get): bool => $get('audience') === 'class')->required(fn (Get $get): bool => $get('audience') === 'class')
                ->helperText('Kelas tahun ajaran aktif.'),
            DateTimePicker::make('publish_at')->label('Tayang mulai')->seconds(false)->helperText('Kosongkan = langsung tayang.'),
            DateTimePicker::make('expires_at')->label('Berakhir')->seconds(false)->after('publish_at')->helperText('Kosongkan = tidak berakhir.'),
            Toggle::make('is_pinned')->label('Sematkan di atas'),
            Toggle::make('is_published')->label('Terbitkan')->default(true),
            FileUpload::make('attachment_path')->label('Lampiran (opsional)')
                ->disk('local')->directory('announcements')->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)->storeFileNamesIn('attachment_name')->openable()->downloadable()
                ->helperText('PDF atau gambar, maksimal 5 MB.')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                IconColumn::make('is_pinned')->label('')->icon(fn ($state) => $state ? Heroicon::Star : null)->color('warning'),
                TextColumn::make('title')->label('Judul')->searchable()->limit(60)->weight('bold'),
                TextColumn::make('audience')->label('Untuk')->badge()->formatStateUsing(fn ($state) => self::AUDIENCE[$state] ?? $state),
                TextColumn::make('publish_at')->label('Tayang')->dateTime('d M Y H:i')->placeholder('Langsung'),
                TextColumn::make('expires_at')->label('Berakhir')->dateTime('d M Y H:i')->placeholder('-'),
                IconColumn::make('is_published')->label('Terbit')->boolean(),
                IconColumn::make('attachment_path')->label('Lampiran')->boolean()->state(fn (Announcement $record) => filled($record->attachment_path)),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnnouncements::route('/'),
            'create' => CreateAnnouncement::route('/create'),
            'edit' => EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
