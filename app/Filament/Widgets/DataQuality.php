<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DataQuality extends StatsOverviewWidget
{
    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Kelengkapan data siswa aktif';

    protected function getStats(): array
    {
        $m = SchoolMetrics::get();

        $stat = function (string $label, ?int $n, string $ok, string $bad): Stat {
            if ($n === null) {
                return Stat::make($label, '-')->description('Tidak dapat dihitung')->color('gray');
            }

            return Stat::make($label, number_format($n, 0, ',', '.'))
                ->description($n === 0 ? $ok : $bad)
                ->descriptionIcon($n === 0 ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle')
                ->color($n === 0 ? 'success' : 'warning');
        };

        return [
            $stat('Tanpa NISN', $m['no_nisn'], 'Semua lengkap', 'Siswa belum bisa login (NISN = username)'),
            $stat('Tanpa tanggal lahir', $m['no_birth'], 'Semua lengkap', 'Password awal tidak bisa dibuat'),
            $stat('Tanpa data orang tua', $m['no_guardian'], 'Semua lengkap', 'Perlu dilengkapi operator'),
            $stat('Belum punya kelas', $m['no_class'], 'Semua sudah berkelas', 'Tidak tampil di daftar kelas tahun ini'),
        ];
    }
}
