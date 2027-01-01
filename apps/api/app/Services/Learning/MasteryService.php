<?php

namespace App\Services\Learning;

use App\Models\KpState;
use App\Support\Owner;

class MasteryService
{
    /**
     * 记录一次答题证据，更新掌握度与间隔重复计划（按当前归属者隔离）。
     */
    public function record(int $examId, int $kpId, bool $correct, int $difficulty = 3, ?float $timeSec = null): KpState
    {
        $state = Owner::scope(KpState::where('exam_id', $examId)->where('knowledge_point_id', $kpId))->first();
        if (! $state) {
            $state = Owner::apply(new KpState(['exam_id' => $examId, 'knowledge_point_id' => $kpId]));
        }

        $state->attempts = (int) ($state->attempts ?? 0) + 1;
        if ($correct) {
            $state->correct = (int) ($state->correct ?? 0) + 1;
            $state->correct_streak = (int) ($state->correct_streak ?? 0) + 1;
        } else {
            $state->correct_streak = 0;
        }

        $recent = is_array($state->recent) ? $state->recent : [];
        $recent[] = ['c' => $correct, 'd' => max(1, min(5, $difficulty)), 't' => time()];
        if (count($recent) > 24) {
            $recent = array_slice($recent, -24);
        }
        $state->recent = $recent;

        $state->mastery = round($this->computeMastery($recent), 1);
        $state->level = $this->level((int) $state->attempts, (float) $state->mastery, (int) $state->correct_streak);
        $state->srs = $this->nextSrs(is_array($state->srs) ? $state->srs : [], $correct, $timeSec);
        $state->last_practiced_at = now();
        $state->save();

        return $state;
    }

    /**
     * 贝叶斯式加权正确率：先验 1.6 次「24% 正确率」的虚拟作答，
     * 越近、越难的答对权重越高；答错权重略高于答对。
     */
    public function computeMastery(array $recent): float
    {
        $num = 0.4;   // 先验正确量 = 1.6 × 25%
        $den = 1.6;
        $now = time();

        foreach ($recent as $r) {
            $t = (int) ($r['t'] ?? $now);
            $ageDays = max(0, ($now - $t) / 86400);
            $recency = 0.5 ** ($ageDays / 30); // 30 天半衰
            $d = max(1, min(5, (int) ($r['d'] ?? 3)));
            $weight = ($r['c'] ?? false) ? (0.9 + 0.15 * $d) : (1.0 + 0.1 * $d);
            $weight *= $recency;
            $den += $weight;
            if ($r['c'] ?? false) {
                $num += $weight;
            }
        }

        return min(100, max(0, 100 * $num / $den));
    }

    public function level(int $attempts, float $mastery, int $streak): string
    {
        if ($attempts <= 0) {
            return 'untouched';
        }
        if ($mastery < 50) {
            return 'weak';
        }
        if ($mastery < 70) {
            return 'learning';
        }
        if ($mastery < 85 || $streak < 2) {
            return 'familiar';
        }

        return 'mastered';
    }

    /**
     * 简化版 SM-2 间隔重复：1 → 3 → 7 → 15 → 30 → 60 天；答错则 12 小时后重来。
     */
    public function nextSrs(array $srs, bool $correct, ?float $timeSec = null): array
    {
        $srs = array_merge([
            'ease' => 2.5,
            'interval_days' => 0,
            'reps' => 0,
            'lapses' => 0,
            'due_at' => null,
            'last_quality' => null,
        ], $srs);

        if ($correct) {
            $srs['reps'] = (int) $srs['reps'] + 1;
            $srs['ease'] = round(min(3.0, (float) $srs['ease'] + 0.05), 2);
            $table = [1, 3, 7, 15, 30, 60];
            $base = $table[min(max((int) $srs['reps'] - 1, 0), count($table) - 1)];
            $srs['interval_days'] = round($base * ((float) $srs['ease'] / 2.5), 1);
            $srs['last_quality'] = ($timeSec !== null && $timeSec <= 20) ? 5 : 4;
            $due = time() + (int) round($srs['interval_days'] * 86400);
        } else {
            $srs['lapses'] = (int) $srs['lapses'] + 1;
            $srs['reps'] = 0;
            $srs['ease'] = round(max(1.3, (float) $srs['ease'] - 0.2), 2);
            $srs['interval_days'] = 0.5;
            $srs['last_quality'] = 2;
            $due = time() + 12 * 3600;
        }
        $srs['due_at'] = $due;

        return $srs;
    }
}
