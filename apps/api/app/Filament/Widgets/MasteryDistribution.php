<?php

namespace App\Filament\Widgets;

use App\Filament\Support\Options;
use App\Models\KpState;
use Filament\Widgets\ChartWidget;

class MasteryDistribution extends ChartWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 3;

    protected ?string $heading = '知识点掌握度分布';

    protected ?string $description = '按全部考试的知识点状态统计（未练习的知识点不计入）';

    protected int|string|array $columnSpan = 1;

    protected function getData(): array
    {
        $counts = KpState::query()
            ->selectRaw('level, count(*) as total')
            ->groupBy('level')
            ->pluck('total', 'level');

        $levels = ['mastered', 'familiar', 'learning', 'weak', 'untouched'];
        $colors = [
            'mastered' => '#2e7d5b',
            'familiar' => '#356885',
            'learning' => '#b4520a',
            'weak' => '#b4425a',
            'untouched' => '#8b8171',
        ];

        return [
            'labels' => array_map(fn (string $lv) => Options::LEVELS[$lv], $levels),
            'datasets' => [
                [
                    'label' => '知识点数',
                    'data' => array_map(fn (string $lv) => (int) ($counts[$lv] ?? 0), $levels),
                    'backgroundColor' => array_map(fn (string $lv) => $colors[$lv], $levels),
                    'borderWidth' => 0,
                ],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['position' => 'bottom'],
            ],
            'cutout' => '58%',
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
