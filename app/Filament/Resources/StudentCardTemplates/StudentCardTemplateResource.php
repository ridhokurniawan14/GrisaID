<?php

namespace App\Filament\Resources\StudentCardTemplates;

use App\Filament\Resources\StudentCardTemplates\Pages\CreateStudentCardTemplate;
use App\Filament\Resources\StudentCardTemplates\Pages\EditStudentCardTemplate;
use App\Filament\Resources\StudentCardTemplates\Pages\ListStudentCardTemplates;
use App\Models\StudentCardTemplate;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class StudentCardTemplateResource extends Resource
{
    protected static ?string $model = StudentCardTemplate::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;
    protected static string|UnitEnum|null $navigationGroup = 'Data Master';
    protected static ?string $navigationLabel = 'Template Kartu';
    protected static ?string $modelLabel = 'template kartu';
    protected static ?string $pluralModelLabel = 'template kartu pelajar';
    protected static ?int $navigationSort = 95;

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    /** Desain harus berukuran kartu CR80 (rasio 1011:638, toleransi 3%), minimal 1011 px lebar. */
    private static function sizeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $path = is_object($value) && method_exists($value, 'getRealPath') ? $value->getRealPath() : null;
            $info = $path ? @getimagesize($path) : false;
            if (! $info) {
                return;
            }
            [$w, $h] = $info;
            if ($w < 1011 || abs(($w / $h) - (1011 / 638)) > 0.05) {
                $fail('Ukuran desain harus 1011 × 638 piksel (kartu CR80, 300 dpi). Yang diunggah: ' . $w . ' × ' . $h . '.');
            }
        };
    }

    private static function upload(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)->label($label)
            ->disk('local')->directory('card-templates')->visibility('private')
            ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
            ->maxSize(4096)->openable()->downloadable()
            ->rules([fn(): Closure => self::sizeRule()])
            ->helperText('PNG/JPG, 1011 × 638 px, maksimal 4 MB. Biarkan area foto, teks, dan QR kosong sesuai panduan.');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('entry_year')->label('Angkatan (tahun masuk)')->numeric()->minValue(2000)->maxValue(2100)
                ->unique(ignoreRecord: true)
                ->helperText('Contoh 2024. Kosongkan untuk template umum, dipakai angkatan yang belum punya template sendiri.'),
            ColorPicker::make('text_color')->label('Warna teks data')->default('#111827')->required(),
            self::upload('front_path', 'Desain depan'),
            self::upload('back_path', 'Desain belakang'),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('entry_year', 'desc')
            ->columns([
                TextColumn::make('entry_year')->label('Angkatan')->placeholder('Umum (cadangan)')->sortable(),
                IconColumn::make('front_path')->label('Depan')->boolean()->state(fn(StudentCardTemplate $record) => filled($record->front_path)),
                IconColumn::make('back_path')->label('Belakang')->boolean()->state(fn(StudentCardTemplate $record) => filled($record->back_path)),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('updated_at')->label('Diubah')->dateTime('d M Y H:i'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudentCardTemplates::route('/'),
            'create' => CreateStudentCardTemplate::route('/create'),
            'edit' => EditStudentCardTemplate::route('/{record}/edit'),
        ];
    }
}
