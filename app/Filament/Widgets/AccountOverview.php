<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AccountOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Akun login GrisaKAD';

    protected function getStats(): array
    {
        $m = SchoolMetrics::get();
        $students = (int) $m['active_students'];
        $accounts = (int) $m['student_accounts'];
        $missing = max(0, $students - $accounts);

        return [
            Stat::make('Akun siswa', number_format($accounts, 0, ',', '.').' / '.number_format($students, 0, ',', '.'))
                ->description($missing > 0 ? $missing.' siswa aktif belum punya akun' : 'Semua siswa aktif sudah punya akun')
                ->descriptionIcon($missing > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($missing > 0 ? 'warning' : 'success'),
            Stat::make('Akun guru', number_format((int) $m['teacher_accounts'], 0, ',', '.'))
                ->description('Dari '.number_format((int) $m['teachers'], 0, ',', '.').' guru aktif')
                ->descriptionIcon('heroicon-m-key')
                ->color('info'),
            Stat::make('Belum ganti password', number_format((int) $m['must_change'], 0, ',', '.'))
                ->description('Belum pernah masuk atau belum mengganti password awal')
                ->descriptionIcon('heroicon-m-lock-closed')
                ->color('gray'),
        ];
    }
}
