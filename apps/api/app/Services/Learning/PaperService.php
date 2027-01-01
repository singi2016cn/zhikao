<?php

namespace App\Services\Learning;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;
use App\Support\Owner;
use Illuminate\Support\Collection;

class PaperService
{
    public const KIND_LABELS = [
        'diagnostic' => '摸底诊断卷',
        'standard' => '标准模拟卷',
        'targeted' => '靶向强化卷',
        'mock' => '模拟考试',
        'chapter' => '章节练习',
        'mistake' => '错题重做',
        'review' => '今日复习',
    ];

    public const TYPE_ORDER = ['single', 'multiple', 'judge', 'short'];

    public const TYPE_LABELS = ['single' => '单选题', 'multiple' => '多选题', 'judge' => '判断题', 'short' => '简答题'];

    /** 每题分值（可在试卷 score_rule 中覆盖） */
    public const SCORE_RULE = ['single' => 2, 'multiple' => 3, 'judge' => 1, 'short' => 10];

    public function defaultCounts(string $kind): array
    {
        $counts = match ($kind) {
            'diagnostic' => ['single' => 14, 'multiple' => 3, 'judge' => 3],
            'standard' => ['single' => 22, 'multiple' => 4, 'judge' => 4],
            'targeted' => ['single' => 12, 'multiple' => 2, 'judge' => 2],
            'mock' => ['single' => 30, 'multiple' => 5, 'judge' => 5],
            'chapter' => ['single' => 8, 'multiple' => 2, 'judge' => 2],
            default => ['single' => 8, 'multiple' => 2, 'judge' => 1, 'short' => 0],
        };

        return array_merge(['single' => 0, 'multiple' => 0, 'judge' => 0, 'short' => 0], $counts);
    }

    /**
     * 题库中带年份标签题目的最新年份（用于默认推荐最新年度习题；无年份题库返回 null）。
     */
    public function defaultQuestionYear(Exam $exam): ?int
    {
        $max = Question::where('exam_id', $exam->id)->max('year');

        return $max !== null ? (int) $max : null;
    }

    public function defaultDuration(string $kind): int
    {
        return match ($kind) {
            'diagnostic' => 25,
            'standard' => 45,
            'targeted' => 20,
            'mock' => 50,
            'chapter' => 15,
            default => 20,
        };
    }

    public function templates(): array
    {
        return [
            ['id' => 'diagnostic', 'name' => '摸底诊断卷', 'desc' => '覆盖全大纲，快速定位薄弱章节', 'counts' => ['single' => 14, 'multiple' => 3, 'judge' => 3], 'minutes' => 25],
            ['id' => 'standard', 'name' => '标准模拟卷', 'desc' => '按章节均衡抽题，检验综合水平', 'counts' => ['single' => 22, 'multiple' => 4, 'judge' => 4], 'minutes' => 45],
            ['id' => 'targeted', 'name' => '靶向强化卷', 'desc' => '根据错题与掌握度，定向聚焦薄弱知识点', 'counts' => ['single' => 12, 'multiple' => 2, 'judge' => 2], 'minutes' => 20],
            ['id' => 'mock', 'name' => '模拟考试', 'desc' => '整卷限时，还原考场节奏', 'counts' => ['single' => 30, 'multiple' => 5, 'judge' => 5], 'minutes' => 50],
            ['id' => 'chapter', 'name' => '章节练习', 'desc' => '自选章节或知识点进行专项突破', 'counts' => ['single' => 8, 'multiple' => 2, 'judge' => 2], 'minutes' => 15],
        ];
    }

    /**
     * 从题库中按「章节均衡 + 新鲜度 + 知识点权重 + 难度 + 错题」加权抽题。
     */
    public function pickFromBank(Exam $exam, array $counts, array $opts = []): Collection
    {
        $types = array_values(array_filter(self::TYPE_ORDER, fn ($t) => ($counts[$t] ?? 0) > 0));
        if (empty($types)) {
            return collect();
        }

        $query = Question::where('exam_id', $exam->id)->whereIn('type', $types)->with('knowledgePoints');
        if (! empty($opts['chapter_ids'])) {
            $query->whereIn('chapter_id', array_map('intval', $opts['chapter_ids']));
        }
        $questions = $query->get();

        $kpFilter = array_map('intval', $opts['kp_ids'] ?? []);
        if (! empty($kpFilter)) {
            $questions = $questions->filter(function ($q) use ($kpFilter) {
                return count(array_intersect($q->knowledgePoints->pluck('id')->all(), $kpFilter)) > 0;
            })->values();
        }
        if (! empty($opts['include_ids'])) {
            $include = array_map('intval', $opts['include_ids']);
            $questions = $questions->filter(fn ($q) => in_array($q->id, $include, true))->values();
        }

        $recent = $opts['recent_ids'] ?? [];
        $weightMap = $opts['kp_weights'] ?? [];
        $focusPreferred = ! empty($opts['focus_preferred']);
        $mistakeIds = $opts['mistake_ids'] ?? [];
        $targetYear = isset($opts['year']) && $opts['year'] !== null && $opts['year'] !== '' ? (int) $opts['year'] : null;
        $diffPref = match ($opts['difficulty'] ?? 'balanced') {
            'easy' => [1 => 0.55, 2 => 0.45, 3 => 0.15, 4 => -0.2, 5 => -0.45],
            'hard' => [1 => -0.45, 2 => -0.15, 3 => 0.2, 4 => 0.45, 5 => 0.4],
            default => [1 => 0.1, 2 => 0.35, 3 => 0.45, 4 => 0.25, 5 => 0.05],
        };

        $byType = $questions->groupBy('type');
        $selected = collect();
        $selectedChapterCount = [];

        foreach ($types as $type) {
            $pool = collect($byType->get($type, []))->values();
            $need = (int) $counts[$type];
            for ($i = 0; $i < $need && $pool->count() > 0; $i++) {
                $bestIdx = 0;
                $bestScore = -INF;
                foreach ($pool as $idx => $q) {
                    $score = mt_rand() / mt_getrandmax() * 0.45;
                    $score += in_array($q->id, $recent, true) ? -4.0 : 0.55;
                    $score += 1.35 / (1 + ($selectedChapterCount[$q->chapter_id] ?? 0));
                    if (! empty($weightMap)) {
                        $w = 0.0;
                        foreach ($q->knowledgePoints as $kp) {
                            $w = max($w, (float) ($weightMap[$kp->id] ?? 0));
                        }
                        if ($w > 0) {
                            $score += $w * 3.2;
                        } elseif ($focusPreferred) {
                            $score -= 1.0;
                        }
                    }
                    if (in_array($q->id, $mistakeIds, true)) {
                        $score += 0.75;
                    }
                    if ($targetYear !== null && (int) ($q->year ?? 0) === $targetYear) {
                        // 年份优先：远大于其它权重项之和，保证同年题目充足时全部优先入选，不足再由其它年份补足
                        $score += 10.0;
                    }
                    $score += $diffPref[$q->difficulty] ?? 0;
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestIdx = $idx;
                    }
                }
                $q = $pool->get($bestIdx);
                $pool->forget($bestIdx);
                $pool = $pool->values();
                $selected->push($q);
                $selectedChapterCount[$q->chapter_id] = ($selectedChapterCount[$q->chapter_id] ?? 0) + 1;
            }
        }

        return $selected;
    }

    /**
     * 合并题库题与 AI 题，按题型与章节顺序排序，并按 counts 截断。
     */
    public function orderQuestions(Exam $exam, Collection $questions, array $counts = []): Collection
    {
        $positions = $exam->chapters()->pluck('position', 'id');
        $grouped = $questions->groupBy('type');
        $out = collect();

        foreach (self::TYPE_ORDER as $type) {
            $items = collect($grouped->get($type, []))->values();
            if (! empty($counts) && array_key_exists($type, $counts)) {
                $items = $items->take((int) $counts[$type]);
            }
            $items = $items->sortBy(fn ($q) => sprintf('%04d-%08d', $positions[$q->chapter_id] ?? 999, $q->id))->values();
            $out = $out->concat($items);
        }

        return $out->values();
    }

    public function countByType(Collection $questions): array
    {
        $counts = array_fill_keys(self::TYPE_ORDER, 0);
        foreach ($questions as $q) {
            $counts[$q->type] = ($counts[$q->type] ?? 0) + 1;
        }

        return $counts;
    }

    public function missingCounts(array $requested, array $have): array
    {
        $missing = [];
        foreach (self::TYPE_ORDER as $type) {
            $missing[$type] = max(0, (int) ($requested[$type] ?? 0) - (int) ($have[$type] ?? 0));
        }

        return $missing;
    }

    public function recentQuestionIds(Exam $exam): array
    {
        $ids = [];
        $papers = Owner::scope(Paper::where('exam_id', $exam->id))->orderByDesc('id')->limit(4)->get();
        foreach ($papers as $paper) {
            $ids = array_merge($ids, array_map('intval', $paper->question_ids ?? []));
        }
        $attempts = Owner::scope(Attempt::where('exam_id', $exam->id)->where('status', 'submitted'))->orderByDesc('id')->limit(4)->get();
        foreach ($attempts as $attempt) {
            $ids = array_merge($ids, array_map('intval', array_keys($attempt->answers ?? [])));
        }

        return array_values(array_unique($ids));
    }

    /**
     * 近期做过的题干（供 AI 命题时避免重复）。
     */
    public function recentStems(Exam $exam, int $limit = 8): array
    {
        $recentIds = array_slice(array_reverse($this->recentQuestionIds($exam)), 0, $limit);

        return Question::whereIn('id', $recentIds)->pluck('stem')->all();
    }

    public function createPaper(Exam $exam, string $kind, Collection $questions, ?string $title = null, ?int $durationMin = null, array $meta = []): Paper
    {
        $rule = self::SCORE_RULE;
        $total = 0.0;
        foreach ($questions as $q) {
            $total += (float) ($rule[$q->type] ?? 2);
        }
        $total = round($total, 1);
        $pass = round($total * (float) $exam->pass_ratio, 1);

        $year = isset($meta['year']) && $meta['year'] !== null && $meta['year'] !== '' ? (int) $meta['year'] : null;

        $paper = Owner::apply(Paper::create([
            'exam_id' => $exam->id,
            'title' => $title ?: (($year ? $year.' 年' : '').(self::KIND_LABELS[$kind] ?? '练习卷').' · '.now()->format('n月j日 H:i')),
            'kind' => $kind,
            'year' => $year,
            'question_ids' => $questions->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'duration_min' => $durationMin ?: $this->defaultDuration($kind),
            'total_score' => $total,
            'pass_score' => $pass,
            'score_rule' => $rule,
            'status' => 'ready',
            'meta' => $meta,
        ]));
        $paper->save();

        return $paper;
    }
}
