<?php

namespace App\Filament\Widgets;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Question;
use App\Services\Ai\AiClient;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OverviewStats extends StatsOverviewWidget
{
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $examCount = Exam::count();
        $kpCount = KnowledgePoint::count();
        $questionCount = Question::count();
        $paperCount = \App\Models\Paper::count();

        $attemptCount = Attempt::count();
        $submittedCount = Attempt::where('status', 'submitted')->count();
        $avgRate = Attempt::query()
            ->where('status', 'submitted')
            ->where('total_score', '>', 0)
            ->selectRaw('avg(score / total_score) as rate')
            ->value('rate');

        $openMistakes = Mistake::where('status', 'open')->count();
        $masteredMistakes = Mistake::where('status', 'mastered')->count();

        $now = now()->timestamp;
        $dueCount = KpState::query()
            ->whereNotNull('srs')
            ->get(['srs'])
            ->filter(fn (KpState $s) => (int) ($s->srs['due_at'] ?? 0) > 0 && (int) $s->srs['due_at'] <= $now)
            ->count();

        $avgMastery = KpState::query()->avg('mastery');

        return [
            Stat::make('考试与题库', $examCount.' 场')
                ->description("{$kpCount} 个知识点 · {$questionCount} 道题 · {$paperCount} 份试卷")
                ->descriptionIcon(Heroicon::OutlinedAcademicCap)
                ->color('primary'),
            Stat::make('累计作答', $attemptCount.' 次')
                ->description('已交卷 '.$submittedCount.' 次')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('info'),
            Stat::make('平均得分率', $avgRate !== null ? round((float) $avgRate * 100).'%' : '—')
                ->description('按已交卷作答统计')
                ->descriptionIcon(Heroicon::OutlinedChartBar)
                ->color('success'),
            Stat::make('待攻克错题', (string) $openMistakes)
                ->description("已攻克 {$masteredMistakes} 道 · 到期复习 {$dueCount} 个知识点 · 平均掌握度 ".(int) round((float) $avgMastery).'%')
                ->descriptionIcon(Heroicon::OutlinedLightBulb)
                ->color('warning'),
        ];
    }
}
