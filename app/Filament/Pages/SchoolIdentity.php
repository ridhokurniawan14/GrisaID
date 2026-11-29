<?php

namespace App\Filament\Pages;

use App\Models\SchoolSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Identitas Sekolah: nama, alamat, dan logo yang dipakai GrisaKAD (login, header, ikon tab) lewat GET /api/v1/branding.
 *
 * @property-read Schema $form
 */
class SchoolIdentity extends Page
{
    protected string $view = 'filament.pages.school-identity';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    public static function getNavigationLabel(): string
    {
        return 'Identitas Sekolah';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Pengaturan';
    }

    public static function getNavigationSort(): ?int
    {
        return 5;
    }

    public function getTitle(): string
    {
        return 'Identitas Sekolah';
    }

    public function mount(): void
    {
        $this->form->fill(SchoolSetting::current()->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Identitas')
                        ->schema([
                            TextInput::make('name')->label('Nama sekolah')->required()->maxLength(255),
                            TextInput::make('short_name')->label('Nama singkat')->maxLength(50),
                            TextInput::make('city')->label('Kota')->maxLength(255),
                            TextInput::make('phone')->label('Telepon')->tel()->maxLength(30),
                            Textarea::make('address')->label('Alamat')->rows(2)->columnSpanFull(),
                        ])
                        ->columns(2),
                    Section::make('Logo')
                        ->schema([
                            // SVG sengaja tidak diizinkan (bisa memuat skrip).
                            FileUpload::make('logo_path')
                                ->label('Logo sekolah')
                                ->image()
                                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                                ->maxSize(1024)
                                ->disk('public')
                                ->directory('school')
                                ->visibility('public')
                                ->helperText('PNG, JPG, atau WebP, maksimal 1 MB. Sebaiknya persegi dan latar transparan. Tampil di GrisaKAD (halaman login, header, dan ikon tab browser).'),
                        ]),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('Simpan')->submit('save')->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->record(SchoolSetting::current())
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = array_map(fn ($value) => $value === '' ? null : $value, $this->form->getState());

        SchoolSetting::current()->fill($data)->save();

        Notification::make()->success()->title('Identitas sekolah disimpan')->duration(5000)->send();

        $this->redirect(static::getUrl());
    }
}
