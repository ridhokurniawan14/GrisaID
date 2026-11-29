<?php

namespace App\Filament\Pages;

use App\Support\GateReportPdf;
use App\Support\GateReportService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Rekap & cetak laporan absensi gerbang (PDF berkop sekolah, per kelas, dengan tanda tangan petugas). */
class GateReport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'Kehadiran';

    protected static ?string $navigationLabel = 'Laporan Absensi';

    protected static ?string $title = 'Laporan Absensi Gerbang';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.gate-report';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->account_type === 'staff';
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function preset(string $key): void
    {
        [$this->from, $this->to] = match ($key) {
            'today' => [now()->toDateString(), now()->toDateString()],
            '7' => [now()->subDays(6)->toDateString(), now()->toDateString()],
            'lastmonth' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'semester' => [now()->month >= 7 ? now()->year . '-07-01' : now()->year . '-01-01', now()->toDateString()],
            default => [now()->startOfMonth()->toDateString(), now()->toDateString()],
        };
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = GateReportService::build($this->from ?: now()->toDateString(), $this->to ?: now()->toDateString());

        return ['report' => $report, 'top' => GateReportService::topAlpa($report)];
    }

    private function classOptions(): array
    {
        return ['all' => 'Semua kelas (ringkasan + per kelas)'] + DB::table('classrooms as c')->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
            ->where('y.is_active', true)->orderBy('c.name')->pluck('c.name', 'c.id')->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Unduh PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->modalHeading('Unduh laporan absensi (PDF)')
                ->modalSubmitActionLabel('Unduh')
                ->fillForm(fn(): array => ['from' => $this->from, 'to' => $this->to, 'class' => 'all', 'officer' => auth()->user()?->name])
                ->schema([
                    DatePicker::make('from')->label('Dari tanggal')->required(),
                    DatePicker::make('to')->label('Sampai tanggal')->required()->afterOrEqual('from'),
                    Select::make('class')->label('Kelas')->options(fn() => $this->classOptions())->searchable()->required(),
                    TextInput::make('officer')->label('Nama petugas absensi gerbang (tanda tangan)')->maxLength(120),
                    TextInput::make('officer_nip')->label('NIP / keterangan (opsional)')->maxLength(60),
                ])
                ->action(function (array $data) {
                    $all = ($data['class'] ?? 'all') === 'all';
                    $report = GateReportService::build($data['from'], $data['to'], $all ? null : (int) $data['class']);
                    $binary = GateReportPdf::make($report, (string) ($data['officer'] ?? ''), (string) ($data['officer_nip'] ?? ''), $all, (string) auth()->user()?->name);

                    return response()->streamDownload(function () use ($binary): void {
                        echo $binary;
                    }, 'laporan-absensi-gerbang-' . $data['from'] . '_' . $data['to'] . '.pdf', ['Content-Type' => 'application/pdf']);
                }),
        ];
    }
}
