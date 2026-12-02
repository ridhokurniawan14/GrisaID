<?php

namespace App\Filament\Resources\AcademicEvents\Pages;

use App\Filament\Resources\AcademicEvents\AcademicEventResource;
use App\Support\AcademicEventImporter;
use App\Support\AcademicEventTemplate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ManageAcademicEvents extends ManageRecords
{
    protected static string $resource = AcademicEventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('template')
                    ->label('Unduh template Excel')->icon('heroicon-o-arrow-down-tray')
                    ->action(fn() => AcademicEventTemplate::download()),

                Action::make('import')
                    ->label('Impor dari Excel')->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Impor kalender akademik dari Excel')
                    ->modalDescription('Pakai template (menu "Unduh template Excel"). Petunjuk pengisian ada di lembar "Petunjuk" pada berkas itu.')
                    ->modalSubmitActionLabel('Proses')
                    ->schema([
                        FileUpload::make('file')->label('Berkas .xlsx')->required()->disk('local')->directory('tmp-imports')->visibility('private')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(2048),
                        Toggle::make('check_only')->label('Periksa saja, jangan simpan dulu')->default(true),
                    ])
                    ->action(function (array $data): void {
                        $path = Storage::disk('local')->path($data['file']);

                        try {
                            $r = (new AcademicEventImporter())->import($path, (bool) ($data['check_only'] ?? true));
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->title('Berkas tidak bisa dibaca')->body('Pastikan berkas .xlsx dari template.')->danger()->send();

                            return;
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }

                        $check = (bool) ($data['check_only'] ?? true);
                        $body = ($check ? "Hasil pemeriksaan (belum disimpan): " : 'Tersimpan: ') . "{$r['created']} agenda baru, {$r['skipped']} dilewati (sudah ada)."
                            . ($r['errors'] ? "\n\nKesalahan ({$r['created']} baris benar):\n" . implode("\n", array_slice($r['errors'], 0, 10)) . (count($r['errors']) > 10 ? "\n… dan " . (count($r['errors']) - 10) . ' lainnya' : '') : '');

                        Notification::make()->title($r['errors'] ? 'Impor selesai dengan catatan' : ($check ? 'Berkas siap diimpor' : 'Impor selesai'))
                            ->body($body)->color($r['errors'] ? 'warning' : 'success')->persistent()->send();
                    }),

            ])->label('Excel')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            CreateAction::make(),
        ];
    }
}
