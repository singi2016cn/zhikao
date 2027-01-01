<?php

namespace App\Services\Learning;

use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;

class LocalAnalyzer
{
    public const ERROR_TYPES = [
        'concept' => '概念不清',
        'memory' => '记忆混淆',
        'careless' => '审题失误',
        'calc' => '计算失误',
        'blindspot' => '知识盲区',
        'method' => '方法不当',
    ];

    /**
     * 本地规则初判错误类型（AI 深度诊断可覆盖）。
     */
    public function errorTypeFor(Question $question, array $userAnswer, ?float $timeSec): string
    {
        if (count($userAnswer) === 0) {
            return 'blindspot';
        }
        if ($timeSec !== null && $timeSec < 12 && in_array($question->type, ['single', 'judge'], true)) {
            return 'careless';
        }
        if ($question->type === 'multiple') {
            return 'memory';
        }

        return 'concept';
    }

    /**
     * 生成规则版学情分析。
     *
     * @param  array<int, array<string, mixed>>  $results
     * @param  array<int, array<string, mixed>>  $effects
     */
    public function analyze(Exam $exam, Paper $paper, array $results, array $effects, float $score, float $totalScore, int $durationSec): array
    {
        $exam->loadMissing('chapters');
        $chapterNames = $exam->chapters->pluck('name', 'id');

        $rate = $totalScore > 0 ? $score / $totalScore : 0.0;
        $passed = $score >= (float) $paper->pass_score;

        // 章节统计
        $byChapter = [];
        foreach ($results as $r) {
            $cid = (int) ($r['chapter_id'] ?? 0);
            if (! isset($byChapter[$cid])) {
                $byChapter[$cid] = ['chapter_id' => $cid, 'name' => $chapterNames[$cid] ?? '未分类', 'total' => 0, 'correct' => 0];
            }
            $byChapter[$cid]['total']++;
            if ($r['is_correct']) {
                $byChapter[$cid]['correct']++;
            }
        }
        $chapterStats = [];
        foreach ($byChapter as $row) {
            $row['rate'] = round($row['correct'] / max(1, $row['total']), 3);
            $chapterStats[] = $row;
        }
        usort($chapterStats, fn ($a, $b) => $a['rate'] <=> $b['rate']);

        // 错误类型分布
        $errorCounts = [];
        $unanswered = 0;
        $multipleTotal = 0;
        $multipleCorrect = 0;
        foreach ($results as $r) {
            if ($r['type'] === 'multiple') {
                $multipleTotal++;
                if ($r['is_correct']) {
                    $multipleCorrect++;
                }
            }
            if (! $r['is_correct']) {
                if (! $r['answered']) {
                    $unanswered++;
                }
                $et = $r['error_type'] ?? 'concept';
                $errorCounts[$et] = ($errorCounts[$et] ?? 0) + 1;
            }
        }
        arsort($errorCounts);
        $errorTypeCounts = [];
        foreach ($errorCounts as $k => $n) {
            $errorTypeCounts[$k] = ['label' => self::ERROR_TYPES[$k] ?? $k, 'count' => $n];
        }

        // 薄弱知识点（按更新后的掌握度）
        $weak = collect($effects)->filter(fn ($e) => $e['after'] < 70)->sortBy('after')->take(6)->values()->all();
        $newlyMastered = collect($effects)->filter(fn ($e) => $e['level'] === 'mastered')->pluck('name')->values()->all();
        $improved = collect($effects)->filter(fn ($e) => $e['after'] - $e['before'] >= 3)->sortByDesc(fn ($e) => $e['after'] - $e['before'])->take(4)->values()->all();

        // 建议
        $suggestions = [];
        if (! $passed) {
            $suggestions[] = '本卷未达及格线：先吃透错题解析，再完成一套「靶向强化卷」，把失分点逐个击破。';
        } elseif ($rate < 0.85) {
            $suggestions[] = '已过及格线，但仍有 '.count($weak).' 个知识点不够稳固，建议用靶向卷集中强化。';
        } else {
            $suggestions[] = '整体掌握良好，保持节奏：用限时模拟卷保温，并重点复习到期知识点。';
        }
        if (! empty($weak)) {
            $names = array_slice(array_column($weak, 'name'), 0, 2);
            $suggestions[] = '优先回看「'.implode('」「', $names).'」的解析与错题，各做 2 道变式题确认掌握。';
        }
        if ($unanswered > 0) {
            $suggestions[] = "本卷有 {$unanswered} 题未作答：先易后难，给每题设置 60–90 秒的时间上限。";
        }
        if ($multipleTotal > 0 && $multipleCorrect / $multipleTotal < 0.6) {
            $suggestions[] = '多选题失分偏多：逐项判断每个选项，拿不准的选项不选，避免整题丢分。';
        }
        if ($passed && empty($weak)) {
            $suggestions[] = '下一步可挑战「模拟考试」限时整卷，检验综合输出能力。';
        }

        $headline = "得分 {$score} / {$totalScore}（".round($rate * 100).'%），'.($passed ? '达到' : '未达到').'及格线。';

        return [
            'headline' => $headline,
            'passed' => $passed,
            'rate' => round($rate, 4),
            'chapter_stats' => $chapterStats,
            'error_type_counts' => $errorTypeCounts,
            'unanswered' => $unanswered,
            'weak_points' => array_map(fn ($e) => ['kp_id' => $e['kp_id'], 'name' => $e['name'], 'mastery' => $e['after'], 'level' => $e['level']], $weak),
            'newly_mastered' => $newlyMastered,
            'improved' => $improved,
            'suggestions' => $suggestions,
            'duration_sec' => $durationSec,
        ];
    }
}
