<?php

namespace App\Filament\Widgets;

use App\Support\SchoolMetrics;
use Filament\Widgets\ChartWidget;

class StudentsPerMajorChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    public function getHeading(): ?string
    {
        return 'Siswa per jurusan dan tingkat';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $rows = SchoolMetrics::get()['by_major'];
        $majors = collect($rows)->pluck('major')->unique()->sort()->values();

        $series = fn (int $grade): array => $majors->map(fn ($m) => (int) collect($rows)->where('major', $m)->where('grade', $grade)->sum('n'))->all();

        return [
            'datasets' => [
                ['label' => 'Kelas X', 'data' => $series(10), 'backgroundColor' => '#f59e0b'],
                ['label' => 'Kelas XI', 'data' => $series(11), 'backgroundColor' => '#10b981'],
                ['label' => 'Kelas XII', 'data' => $series(12), 'backgroundColor' => '#6366f1'],
            ],
            'labels' => $majors->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
