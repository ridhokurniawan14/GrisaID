<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class GenderDonut extends ChartWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '260px';

    public function getHeading(): ?string
    {
        return 'Jenis kelamin siswa';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $g = SchoolMetrics::get()['gender'];
        $l = (int) ($g['L'] ?? 0);
        $p = (int) ($g['P'] ?? 0);
        $total = max(1, $l + $p);

        return [
            'datasets' => [['data' => [$l, $p], 'backgroundColor' => ['#6366f1', '#ec4899']]],
            'labels' => ['Laki-laki · '.$l.' ('.round($l / $total * 100).'%)', 'Perempuan · '.$p.' ('.round($p / $total * 100).'%)'],
        ];
    }

    protected function getOptions(): array|RawJs|null
    {
        return ['plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
