<?php

namespace App\Services\Learning;

use App\Models\Exam;
use App\Models\KpState;
use App\Models\Mistake;
use App\Support\Owner;
use Illuminate\Support\Facades\DB;

class TargetingService
{
    /**
     * 按「重要度 × 未掌握程度 + 到期 + 错题」计算知识点优先级。
     *
     * @return array<int, array<string, mixed>>
     */
    public function priorities(Exam $exam, int $limit = 8, bool $onlyDue = false): array
    {
        $exam->loadMissing('chapters.kps');
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get()->keyBy('knowledge_point_id');
        $now = time();

        $openIds = Owner::scope(Mistake::where('exam_id', $exam->id)->where('status', 'open'))->pluck('question_id')->all();
        $openByKp = [];
        if (! empty($openIds)) {
            $rows = DB::table('question_knowledge_point')->whereIn('question_id', $openIds)->get();
            foreach ($rows as $row) {
                $openByKp[$row->knowledge_point_id] = ($openByKp[$row->knowledge_point_id] ?? 0) + 1;
            }
        }

        $items = [];
        foreach ($exam->chapters as $chapter) {
            foreach ($chapter->kps as $kp) {
                $st = $states->get($kp->id);
                $attempts = $st?->attempts ?? 0;
                $mastery = (float) ($st?->mastery ?? 0);
                $dueAt = $st?->srs['due_at'] ?? null;
                $due = $dueAt !== null && $dueAt <= $now;
                if ($onlyDue && ! $due) {
                    continue;
                }

                $impW = 0.85 + 0.2 * (int) $kp->importance; // 1.05 ~ 1.45
                if ($attempts === 0) {
                    $score = 0.42 * $impW;
                    $reason = '尚未学习';
                } else {
                    $score = (1 - $mastery / 100) * $impW + 0.1;
                    $reason = '掌握度 '.round($mastery).'%';
                    if (($st?->level ?? '') === 'weak') {
                        $reason = '薄弱 · '.$reason;
                    }
                }
                if ($due) {
                    $score += 0.22;
                    $reason .= ' · 到期复习';
                }
                $openMistakes = $openByKp[$kp->id] ?? 0;
                if ($openMistakes > 0) {
                    $score += min(0.24, 0.08 * $openMistakes);
                    $reason .= " · 错题{$openMistakes}";
                }

                $items[] = [
                    'kp_id' => $kp->id,
                    'name' => $kp->name,
                    'chapter_id' => $chapter->id,
                    'chapter_name' => $chapter->name,
                    'importance' => (int) $kp->importance,
                    'mastery' => round($mastery, 1),
                    'level' => $st?->level ?? 'untouched',
                    'attempts' => $attempts,
                    'due' => $due,
                    'due_at' => $dueAt,
                    'open_mistakes' => $openMistakes,
                    'priority' => round($score, 4),
                    'reason' => trim($reason, ' ·'),
                ];
            }
        }

        usort($items, fn ($a, $b) => [$b['priority'], $b['importance']] <=> [$a['priority'], $a['importance']]);

        return array_slice($items, 0, $limit);
    }

    /**
     * 今日到期需复习的知识点。
     */
    public function due(Exam $exam): array
    {
        return $this->priorities($exam, 200, true);
    }

    /**
     * @return array<int, float> kpId => priority
     */
    public function weightMap(array $items): array
    {
        $map = [];
        foreach ($items as $item) {
            $map[$item['kp_id']] = (float) $item['priority'];
        }

        return $map;
    }
}
