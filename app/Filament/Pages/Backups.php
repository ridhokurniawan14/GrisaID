<?php

namespace App\Filament\Pages;

use App\Services\DataReset;
use App\Services\DatabaseBackup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/** Cadangan, pemulihan, dan reset data uji GrisaID. Hanya superadmin. */
class Backups extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Cadangan Data';

    protected static ?string $title = 'Cadangan Data';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.backups';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole((string) config('rbac.superadmin', 'superadmin'));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $svc = app(DatabaseBackup::class);

        return ['status' => $svc->check(), 'backups' => $svc->list(), 'dir' => $svc->dir()];
    }

    private static function passwordField(): TextInput
    {
        return TextInput::make('password')
            ->label('Kata sandi Anda (konfirmasi)')
            ->password()
            ->required()
            ->rule(fn () => function (string $attribute, $value, \Closure $fail): void {
                if (! Hash::check((string) $value, (string) auth()->user()->password)) {
                    $fail('Kata sandi salah.');
                }
            });
    }

    private function logIt(string $message, array $props = []): void
    {
        activity('cadangan')->causedBy(auth()->user())->withProperties($props)->log($message);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('Buat cadangan sekarang')
                ->icon('heroicon-o-arrow-down-tray')
                ->modalHeading('Buat cadangan')
                ->modalSubmitActionLabel('Buat cadangan')
                ->schema([
                    Toggle::make('files')->label('Sertakan foto & lampiran (lebih besar & lebih lama)')->default(false),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $r = app(DatabaseBackup::class)->create('manual', (bool) ($data['files'] ?? false));
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Cadangan gagal')->body($e->getMessage())->persistent()->send();

                        return;
                    }

                    $this->logIt('Membuat cadangan', ['file' => $r['name'], 'berkas' => $r['files']]);
                    Notification::make()->success()->title('Cadangan dibuat')->body($r['name'].' ('.number_format($r['size'] / 1048576, 2).' MB)'.($r['files'] !== null ? ' + '.$r['files'].' berkas' : ''))->send();
                }),

            Action::make('upload')
                ->label('Unggah cadangan')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Unggah berkas cadangan (.dump)')
                ->modalDescription('Untuk memindahkan data dari server lain. Berkas lebih dari ±12 MB atau zip berkas: salin manual ke folder cadangan.')
                ->schema([
                    FileUpload::make('dump')->label('Berkas .dump')->disk('local')->directory('backups/tmp')->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $rel = is_array($data['dump']) ? (string) reset($data['dump']) : (string) $data['dump'];
                        $name = app(DatabaseBackup::class)->import(Storage::disk('local')->path($rel));
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Unggah gagal')->body($e->getMessage())->persistent()->send();

                        return;
                    }

                    $this->logIt('Mengunggah cadangan', ['file' => $name]);
                    Notification::make()->success()->title('Cadangan ditambahkan')->body($name)->send();
                }),

            Action::make('reset')
                ->label('Hapus data uji')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->modalHeading('Hapus data uji / operasional')
                ->modalDescription('Menghapus data yang dipilih secara permanen. Cadangan otomatis dibuat lebih dulu. Siswa, guru, kelas, jadwal, pengguna, peran, dan pengaturan TIDAK dihapus.')
                ->modalSubmitActionLabel('Hapus permanen')
                ->schema(function (): array {
                    $reset = app(DataReset::class);
                    $counts = $reset->counts();

                    return [
                        CheckboxList::make('groups')->label('Yang dihapus')->required()->bulkToggleable()
                            ->options(collect($reset->groups())->map(fn (string $l, string $k): string => $l.' — '.number_format($counts[$k] ?? 0, 0, ',', '.').' data')->all()),
                        TextInput::make('confirm')->label('Ketik HAPUS untuk melanjutkan')->required()->in(['HAPUS'])->validationMessages(['in' => 'Ketik persis: HAPUS']),
                        self::passwordField(),
                    ];
                })
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $keys = array_values((array) $data['groups']);
                        app(DataReset::class)->plan($keys);
                        $backup = app(DatabaseBackup::class)->create('sebelum-reset');
                        $done = app(DataReset::class)->run($keys);
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Penghapusan gagal')->body($e->getMessage())->persistent()->send();

                        return;
                    }

                    $this->logIt('Hapus data uji', ['kelompok' => $keys, 'tabel' => array_column($done, 'table'), 'cadangan' => $backup['name']]);
                    Notification::make()->success()->title('Data dihapus')->body(count($done).' tabel dikosongkan. Cadangan sebelum reset: '.$backup['name'])->persistent()->send();
                }),
        ];
    }

    public function downloadAction(): Action
    {
        return Action::make('download')
            ->action(function (array $arguments) {
                abort_unless(static::canAccess(), 403);
                $this->logIt('Mengunduh cadangan', ['file' => $arguments['file'] ?? '']);

                return response()->download(app(DatabaseBackup::class)->path((string) $arguments['file']));
            });
    }

    public function downloadFilesAction(): Action
    {
        return Action::make('downloadFiles')
            ->action(function (array $arguments) {
                abort_unless(static::canAccess(), 403);
                $this->logIt('Mengunduh berkas cadangan', ['file' => $arguments['file'] ?? '']);

                return response()->download(app(DatabaseBackup::class)->filesPath((string) $arguments['file']));
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->requiresConfirmation()
            ->modalHeading('Hapus cadangan ini?')
            ->color('danger')
            ->action(function (array $arguments): void {
                abort_unless(static::canAccess(), 403);
                app(DatabaseBackup::class)->delete((string) $arguments['file']);
                $this->logIt('Menghapus cadangan', ['file' => $arguments['file']]);
                Notification::make()->success()->title('Cadangan dihapus')->send();
            });
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')
            ->color('warning')
            ->modalHeading('Pulihkan dari cadangan ini?')
            ->modalDescription('SEMUA data saat ini diganti dengan isi cadangan (data setelah waktu cadangan hilang). Cadangan otomatis "sebelum-restore" dibuat lebih dulu. Anda mungkin perlu login ulang.')
            ->modalSubmitActionLabel('Pulihkan')
            ->schema([
                Toggle::make('files')->label('Pulihkan juga foto & lampiran (jika cadangan menyertakannya)')->default(true),
                TextInput::make('confirm')->label('Ketik PULIHKAN untuk melanjutkan')->required()->in(['PULIHKAN'])->validationMessages(['in' => 'Ketik persis: PULIHKAN']),
                self::passwordField(),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless(static::canAccess(), 403);

                try {
                    app(DatabaseBackup::class)->restore((string) $arguments['file'], (bool) ($data['files'] ?? false));
                } catch (\Throwable $e) {
                    Notification::make()->danger()->title('Pemulihan gagal')->body($e->getMessage())->persistent()->send();

                    return;
                }

                Notification::make()->success()->title('Dipulihkan')->body('Dari '.$arguments['file'].'. Jalankan "php artisan migrate" bila cadangan berasal dari versi lama.')->persistent()->send();
            });
    }
}
