<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SchoolOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $m = SchoolMetrics::get();
        $grades = collect($m['by_grade'])->map(fn ($n, $g) => ['10' => 'X', '11' => 'XI', '12' => 'XII'][(string) $g] ?? $g.': '.$n)
            ->map(fn ($label, $g) => $label.' '.$m['by_grade'][$g])->implode(' · ');

        $assigned = (int) $m['homerooms'];
        $classes = (int) $m['classes'];

        return [
            Stat::make('Siswa aktif', number_format((int) $m['students'], 0, ',', '.'))
                ->description($grades !== '' ? $grades : 'Belum ada data kelas')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('primary'),
            Stat::make('Rombel', number_format($classes, 0, ',', '.'))
                ->description($m['year'] ? 'Tahun ajaran '.$m['year'] : 'Belum ada tahun ajaran aktif')
                ->descriptionIcon('heroicon-m-building-office')
                ->color($m['year'] ? 'info' : 'warning'),
            Stat::make('Guru aktif', number_format((int) $m['teachers'], 0, ',', '.'))
                ->description('Terdaftar di GrisaID')
                ->descriptionIcon('heroicon-m-academic-cap')
                ->color('success'),
            Stat::make('Wali kelas terisi', $assigned.' / '.$classes)
                ->description($classes > 0 && $assigned < $classes ? ($classes - $assigned).' kelas belum punya wali' : 'Semua kelas sudah punya wali')
                ->descriptionIcon($classes > 0 && $assigned < $classes ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($classes > 0 && $assigned < $classes ? 'warning' : 'success'),
        ];
    }
}
