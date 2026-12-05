<?php

namespace App\Filament\Pages;

use App\Models\Semester;
use App\Support\ScheduleGenerator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Throwable;

/** Pembuat jadwal otomatis dari Beban Mengajar. Hasil ditinjau dulu, baru diterapkan ke Jadwal Pelajaran. */
class ScheduleGeneratorPage extends Page implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;
    protected static ?string $title = 'Pembuat Jadwal';
    protected static ?string $slug = 'pembuat-jadwal';
    protected string $view = 'filament.pages.schedule-generator';

    public static function getNavigationGroup(): ?string
    {
        return 'Data Master';
    }

    public static function getNavigationSort(): ?int
    {
        return 13;
    }

    protected function getViewData(): array
    {
        $sem = Semester::current();

        return [
            'semester' => $sem,
            'diag' => $sem ? ScheduleGenerator::diagnostics($sem) : null,
            'result' => ScheduleGenerator::pending((int) auth()->id()),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')->label('Buat jadwal otomatis')->icon('heroicon-o-sparkles')
                ->visible(fn (): bool => (bool) Semester::current())
                ->modalHeading('Buat jadwal otomatis')
                ->modalDescription('Hasil ditampilkan dulu dan belum mengubah jadwal sampai kamu klik "Terapkan".')
                ->modalSubmitActionLabel('Mulai')
                ->schema([
                    Select::make('mode')->label('Jadwal yang sudah ada')->required()->default('keep')->options([
                        'keep' => 'Pertahankan, isi yang masih kosong saja',
                        'replace' => 'Buat ulang semuanya (hapus jadwal semester ini saat diterapkan)',
                    ]),
                    Select::make('limit')->label('Waktu mencari')->required()->default(20)->options([10 => '10 detik', 20 => '20 detik', 40 => '40 detik'])
                        ->helperText('Lebih lama = peluang lebih besar untuk jadwal yang lengkap bila beban padat.'),
                    TextInput::make('seed')->label('Angka acak (opsional)')->numeric()->helperText('Ubah angka ini untuk mendapat susunan berbeda.'),
                ])
                ->action(function (array $data): void {
                    $sem = Semester::current();

                    try {
                        $r = ScheduleGenerator::run($sem, (string) $data['mode'], (int) ($data['seed'] ?: random_int(1, 99999)), (float) $data['limit'], (int) auth()->id());
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title('Gagal membuat jadwal')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->title($r['complete'] ? 'Jadwal lengkap tersusun' : 'Jadwal tersusun, ada jam yang belum dapat tempat')
                        ->body($r['placed_hours'].' jam ditempatkan'.($r['unplaced_hours'] ? ', '.$r['unplaced_hours'].' jam belum.' : '.'))
                        ->color($r['complete'] ? 'success' : 'warning')->send();
                }),
        ];
    }

    public function applyAction(): Action
    {
        return Action::make('apply')->label('Terapkan ke Jadwal Pelajaran')->color('success')->icon('heroicon-o-check')
            ->requiresConfirmation()
            ->modalHeading('Terapkan hasil?')
            ->modalDescription(fn (): string => (ScheduleGenerator::pending((int) auth()->id())['mode'] ?? 'keep') === 'replace'
                ? 'Seluruh jadwal semester ini akan DIGANTI dengan hasil ini.'
                : 'Jam kosong akan diisi; jadwal yang sudah ada tidak diubah.')
            ->action(function (): void {
                try {
                    $n = ScheduleGenerator::apply((int) auth()->id());
                    Notification::make()->success()->title('Jadwal diterapkan')->body($n.' jam ditulis ke Jadwal Pelajaran.')->send();
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('Gagal menerapkan')->body('Hasil kedaluwarsa atau bentrok dengan jadwal yang berubah. Buat ulang.')->send();
                }
            });
    }

    public function discardAction(): Action
    {
        return Action::make('discard')->label('Buang hasil')->color('gray')->action(fn () => ScheduleGenerator::discard((int) auth()->id()));
    }
}
