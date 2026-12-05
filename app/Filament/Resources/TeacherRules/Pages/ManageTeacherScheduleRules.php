<?php

namespace App\Filament\Resources\TeacherRules\Pages;

use App\Filament\Resources\TeacherRules\TeacherScheduleRuleResource;
use App\Support\ScheduleTemplates;
use App\Support\TeacherCodeImporter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ManageTeacherScheduleRules extends ManageRecords
{
    protected static string $resource = TeacherScheduleRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('template')->label('Unduh daftar guru (isi kode)')->icon('heroicon-o-arrow-down-tray')->action(fn () => ScheduleTemplates::codes()),
                Action::make('import')->label('Impor kode guru')->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Impor kode guru')->modalSubmitActionLabel('Proses')
                    ->schema([
                        FileUpload::make('file')->label('Berkas .xlsx')->required()->disk('local')->directory('tmp-imports')->visibility('private')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(2048),
                        Toggle::make('check_only')->label('Periksa saja, jangan simpan dulu')->default(true),
                    ])
                    ->action(function (array $data): void {
                        $check = (bool) ($data['check_only'] ?? true);

                        try {
                            $r = (new TeacherCodeImporter())->import(Storage::disk('local')->path($data['file']), $check);
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->danger()->title('Berkas tidak bisa dibaca')->send();

                            return;
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }

                        $body = ($check ? 'Hasil pemeriksaan (belum disimpan): ' : 'Tersimpan: ')."{$r['saved']} kode."
                            .($r['errors'] ? "\n\nKesalahan:\n".implode("\n", array_slice($r['errors'], 0, 12)).(count($r['errors']) > 12 ? "\n… dan ".(count($r['errors']) - 12).' lainnya' : '') : '');

                        Notification::make()->title($r['errors'] ? 'Selesai dengan catatan' : ($check ? 'Berkas siap diimpor' : 'Impor selesai'))
                            ->body($body)->color($r['errors'] ? 'warning' : 'success')->persistent()->send();
                    }),
            ])->label('Excel')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            CreateAction::make(),
        ];
    }
}
