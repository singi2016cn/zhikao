<?php

namespace App\Filament\Widgets;

use App\Models\Attempt;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class AttemptTrendChart extends ChartWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 2;

    protected ?string $heading = '近 14 天作答与得分率';

    protected ?string $description = '柱状为每日交卷次数，折线为当日平均得分率';

    protected int|string|array $columnSpan = 1;

    protected function getData(): array
    {
        $start = Carbon::today()->subDays(13);
        $submitted = Attempt::query()
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $start)
            ->get(['submitted_at', 'score', 'total_score']);

        $labels = [];
        $counts = [];
        $rates = [];

        for ($i = 0; $i < 14; $i++) {
            $day = $start->copy()->addDays($i);
            $labels[] = $day->format('m-d');

            $dayAttempts = $submitted->filter(fn (Attempt $a) => $a->submitted_at?->isSameDay($day));
            $counts[] = $dayAttempts->count();

            $totals = (float) $dayAttempts->sum('total_score');
            $rates[] = $totals > 0 ? round((float) $dayAttempts->sum('score') / $totals * 100, 1) : 0;
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => '交卷次数',
                    'data' => $counts,
                    'backgroundColor' => 'rgba(184, 59, 42, 0.55)',
                    'borderColor' => '#b83b2a',
                    'yAxisID' => 'y',
                ],
                [
                    'label' => '平均得分率（%）',
                    'data' => $rates,
                    'type' => 'line',
                    'borderColor' => '#2e7d5b',
                    'backgroundColor' => 'rgba(46, 125, 91, 0.12)',
                    'fill' => false,
                    'tension' => 0.35,
                    'yAxisID' => 'y1',
                ],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                    'position' => 'left',
                ],
                'y1' => [
                    'beginAtZero' => true,
                    'max' => 100,
                    'position' => 'right',
                    'grid' => ['drawOnChartArea' => false],
                ],
            ],
            'plugins' => [
                'legend' => ['position' => 'bottom'],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
