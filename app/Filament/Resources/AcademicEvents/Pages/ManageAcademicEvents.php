<?php

namespace App\Filament\Resources\AcademicEvents\Pages;

use App\Filament\Resources\AcademicEvents\AcademicEventResource;
use App\Models\AcademicYear;
use App\Support\AcademicEventCopier;
use App\Support\AcademicEventImporter;
use App\Support\AcademicEventTemplate;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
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
                    ->action(fn () => AcademicEventTemplate::download()),

                Action::make('copy')
                    ->label('Salin dari tahun ajaran lain')->icon('heroicon-o-document-duplicate')
                    ->modalHeading('Salin kalender akademik')
                    ->modalDescription('Seluruh agenda tahun ajaran asal disalin ke tahun ajaran tujuan, tanggalnya digeser sejumlah tahun. Agenda yang sudah ada atau bertabrakan dilewati.')
                    ->modalSubmitActionLabel('Proses')
                    ->schema([
                        Select::make('from')->label('Salin dari')->required()->options(fn (): array => AcademicYear::query()->orderByDesc('start_date')->pluck('name', 'id')->all()),
                        Select::make('to')->label('Ke tahun ajaran')->required()->different('from')->default(fn () => AcademicYear::query()->where('is_active', true)->value('id'))
                            ->options(fn (): array => AcademicYear::query()->orderByDesc('start_date')->pluck('name', 'id')->all()),
                        Toggle::make('check_only')->label('Periksa saja, jangan simpan dulu')->default(true),
                    ])
                    ->action(function (array $data): void {
                        $from = AcademicYear::query()->find($data['from']);
                        $to = AcademicYear::query()->find($data['to']);

                        if (! $from || ! $to) {
                            return;
                        }

                        $check = (bool) ($data['check_only'] ?? true);
                        $r = (new AcademicEventCopier())->copy($from, $to, $check);

                        $body = ($check ? 'Hasil pemeriksaan (belum disimpan): ' : 'Tersimpan: ')."{$r['created']} agenda disalin (geser {$r['shift']} tahun), {$r['skipped']} sudah ada."
                            .($r['outside'] ? " {$r['outside']} di luar rentang tahun tujuan." : '')
                            .($r['review'] ? "\n\nPeriksa {$r['review']} libur nasional/keagamaan: tanggalnya sering berpindah tiap tahun." : '')
                            .($r['conflicts'] ? "\n\nDilewati karena bertabrakan:\n".implode("\n", array_slice($r['conflicts'], 0, 8)).(count($r['conflicts']) > 8 ? "\n… dan ".(count($r['conflicts']) - 8).' lainnya' : '') : '');

                        Notification::make()->title($check ? 'Pemeriksaan selesai' : 'Kalender disalin')->body($body)->color($r['conflicts'] ? 'warning' : 'success')->persistent()->send();
                    }),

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
                        $body = ($check ? "Hasil pemeriksaan (belum disimpan): " : 'Tersimpan: ')."{$r['created']} agenda baru, {$r['skipped']} dilewati (sudah ada)."
                            .($r['errors'] ? "\n\nKesalahan ({$r['created']} baris benar):\n".implode("\n", array_slice($r['errors'], 0, 10)).(count($r['errors']) > 10 ? "\n… dan ".(count($r['errors']) - 10).' lainnya' : '') : '');

                        Notification::make()->title($r['errors'] ? 'Impor selesai dengan catatan' : ($check ? 'Berkas siap diimpor' : 'Impor selesai'))
                            ->body($body)->color($r['errors'] ? 'warning' : 'success')->persistent()->send();
                    }),

            ])->label('Excel')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),

            CreateAction::make(),
        ];
    }
}
