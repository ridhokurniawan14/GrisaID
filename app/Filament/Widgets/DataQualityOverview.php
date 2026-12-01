<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\DataQualityPage;
use App\Support\DataQuality;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Ringkasan kualitas data di dashboard; tiap kartu membuka menu Kualitas Data pada pemeriksaan terkait. */
class DataQualityOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 9;

    protected function getStats(): array
    {
        $s = DataQuality::summary();
        $c = $s['counts'];

        return [
            Stat::make('Siap disetor ke Dapodik', $s['percent'] . '%')
                ->description(number_format($s['ready'], 0, ',', '.') . ' dari ' . number_format($s['total'], 0, ',', '.') . ' siswa aktif')
                ->color($s['percent'] >= 95 ? 'success' : ($s['percent'] >= 80 ? 'warning' : 'danger'))
                ->url(DataQualityPage::getUrl()),
            Stat::make('Tanpa tanggal lahir', number_format($c['tgl_lahir_kosong'], 0, ',', '.'))
                ->description('Password awal & cek tagihan butuh ini')
                ->color($c['tgl_lahir_kosong'] ? 'danger' : 'success')
                ->url(DataQualityPage::getUrl(['check' => 'tgl_lahir_kosong'])),
            Stat::make('Tanpa NISN', number_format($c['nisn_kosong'], 0, ',', '.'))
                ->description('Tidak bisa login')
                ->color($c['nisn_kosong'] ? 'danger' : 'success')
                ->url(DataQualityPage::getUrl(['check' => 'nisn_kosong'])),
            Stat::make('Tanpa WA orang tua', number_format($c['wa_ortu_kosong'], 0, ',', '.'))
                ->description('Penagihan WA wali kelas')
                ->color($c['wa_ortu_kosong'] ? 'warning' : 'success')
                ->url(DataQualityPage::getUrl(['check' => 'wa_ortu_kosong'])),
        ];
    }
}
