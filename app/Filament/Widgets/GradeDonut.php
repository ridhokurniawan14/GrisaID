<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class GradeDonut extends ChartWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 1;

    protected ?string $maxHeight = '260px';

    public function getHeading(): ?string
    {
        return 'Siswa per tingkat';
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $by = SchoolMetrics::get()['by_grade'];
        $names = [10 => 'Kelas X', 11 => 'Kelas XI', 12 => 'Kelas XII'];

        return [
            'datasets' => [['data' => array_values($by), 'backgroundColor' => ['#f59e0b', '#10b981', '#6366f1', '#ec4899']]],
            'labels' => array_map(fn ($g) => ($names[(int) $g] ?? 'Kelas '.$g).' · '.$by[$g], array_keys($by)),
        ];
    }

    protected function getOptions(): array|RawJs|null
    {
        return ['plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['x' => ['display' => false], 'y' => ['display' => false]]];
    }
}
