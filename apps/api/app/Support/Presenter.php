<?php

namespace App\Support;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;

class Presenter
{
    public static function stateArray(?KpState $state): ?array
    {
        if (! $state) {
            return null;
        }
        $srs = is_array($state->srs) ? $state->srs : [];
        $dueAt = $srs['due_at'] ?? null;

        return [
            'mastery' => round((float) $state->mastery, 1),
            'level' => $state->level ?: 'untouched',
            'attempts' => (int) $state->attempts,
            'correct' => (int) $state->correct,
            'correct_streak' => (int) $state->correct_streak,
            'due_at' => $dueAt,
            'due' => $dueAt !== null && $dueAt <= time(),
            'interval_days' => $srs['interval_days'] ?? 0,
            'ease' => $srs['ease'] ?? 2.5,
            'reps' => $srs['reps'] ?? 0,
            'lapses' => $srs['lapses'] ?? 0,
            'last_practiced_at' => $state->last_practiced_at?->toIso8601String(),
        ];
    }

    public static function examSummary(Exam $exam): array
    {
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get();
        $kpCount = $exam->knowledgePoints()->count();
        $avg = $kpCount > 0 ? round($states->sum('mastery') / $kpCount, 1) : 0.0;
        $lastAttemptAt = Owner::scope(Attempt::where('exam_id', $exam->id)->where('status', 'submitted'))->max('submitted_at');

        return [
            'id' => $exam->id,
            'name' => $exam->name,
            'category' => $exam->category,
            'directory_item_id' => $exam->directory_item_id,
            'short_name' => $exam->short_name,
            'description' => $exam->description,
            'exam_date' => $exam->exam_date,
            'duration_min' => $exam->duration_min,
            'pass_ratio' => $exam->pass_ratio,
            'color' => $exam->color,
            'source' => $exam->source,
            'chapters_count' => $exam->chapters()->count(),
            'kps_count' => $kpCount,
            'questions_count' => $exam->questions()->count(),
            'papers_count' => $exam->papers()->count(),
            'attempts_count' => Owner::scope(Attempt::where('exam_id', $exam->id)->where('status', 'submitted'))->count(),
            'mastery_avg' => $avg,
            'mastered_count' => $states->where('level', 'mastered')->count(),
            'last_attempt_at' => $lastAttemptAt,
            'created_at' => $exam->created_at?->toIso8601String(),
        ];
    }

    public static function examDetail(Exam $exam, ?int $year = null): array
    {
        $exam->load(['chapters.kps']);
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get()->keyBy('knowledge_point_id');
        $chapters = [];
        $dueCount = 0;

        // 按年份区分的大纲与教材版本：默认返回最新年份版本，指定往年 year 则返回对应年份版本
        $editions = collect($exam->syllabus_editions ?? [])->filter(fn ($e) => is_array($e) && ! empty($e['year']))->sortByDesc('year')->values();
        $syllabusYears = $editions->pluck('year')->map(fn ($y) => (int) $y)->values()->all();
        $defaultYear = $syllabusYears[0] ?? null;
        $selectedYear = $year !== null ? $year : $defaultYear;
        if ($selectedYear !== null && ! empty($syllabusYears) && ! in_array($selectedYear, $syllabusYears, true)) {
            $selectedYear = $defaultYear;
        }
        $edition = $selectedYear !== null ? $editions->firstWhere('year', $selectedYear) : null;
        $kpNotes = is_array($edition['kp_notes'] ?? null) ? $edition['kp_notes'] : [];
        $chapterNotes = is_array($edition['chapter_notes'] ?? null) ? $edition['chapter_notes'] : [];

        foreach ($exam->chapters as $chapter) {
            $kps = [];
            foreach ($chapter->kps as $kp) {
                $state = self::stateArray($states->get($kp->id));
                if ($state && $state['due']) {
                    $dueCount++;
                }
                $kps[] = [
                    'id' => $kp->id,
                    'name' => $kp->name,
                    'summary' => $kpNotes[$kp->name] ?? $kp->summary,
                    'base_summary' => $kp->summary,
                    'summary_year' => $selectedYear,
                    'has_year_summary' => array_key_exists($kp->name, $kpNotes),
                    'importance' => (int) $kp->importance,
                    'position' => (int) $kp->position,
                    'state' => $state,
                ];
            }
            $chapters[] = [
                'id' => $chapter->id,
                'name' => $chapter->name,
                'description' => $chapter->description,
                'year_note' => $chapterNotes[$chapter->name] ?? null,
                'position' => (int) $chapter->position,
                'kps' => $kps,
            ];
        }

        return array_merge(self::examSummary($exam), [
            'chapters' => $chapters,
            'due_count' => $dueCount,
            'open_mistakes' => Owner::scope(Mistake::where('exam_id', $exam->id)->where('status', 'open'))->count(),
            'templates' => app(PaperService::class)->templates(),
            'syllabus_years' => $syllabusYears,
            'default_year' => $defaultYear,
            'selected_year' => $selectedYear,
            'syllabus_edition' => $edition ? [
                'year' => (int) $edition['year'],
                'label' => $edition['label'] ?? ((int) $edition['year'].' 年度考试大纲与教材'),
                'note' => $edition['note'] ?? '',
                'changes' => array_values($edition['changes'] ?? []),
                'is_latest' => (int) $edition['year'] === $defaultYear,
            ] : null,
        ]);
    }

    public static function paperSummary(Paper $paper): array
    {
        $attempts = $paper->relationLoaded('attempts') ? $paper->attempts : Owner::scope(Attempt::where('paper_id', $paper->id))->get();
        $rawCounts = Question::whereIn('id', $paper->question_ids ?? [])
            ->selectRaw('type, count(*) as c')
            ->groupBy('type')
            ->pluck('c', 'type')
            ->all();
        $counts = array_merge(array_fill_keys(PaperService::TYPE_ORDER, 0), array_map('intval', $rawCounts));

        $submitted = $attempts->where('status', 'submitted')->sortByDesc('id')->first();
        $inProgress = $attempts->where('status', 'in_progress')->sortByDesc('id')->first();

        return [
            'id' => $paper->id,
            'exam_id' => $paper->exam_id,
            'title' => $paper->title,
            'kind' => $paper->kind,
            'kind_label' => PaperService::KIND_LABELS[$paper->kind] ?? $paper->kind,
            'year' => $paper->year !== null ? (int) $paper->year : (isset($paper->meta['year']) ? (int) $paper->meta['year'] : null),
            'question_count' => count($paper->question_ids ?? []),
            'counts' => $counts,
            'duration_min' => $paper->duration_min,
            'total_score' => $paper->total_score,
            'pass_score' => $paper->pass_score,
            'status' => $paper->status,
            'meta' => $paper->meta,
            'attempts_count' => $attempts->where('status', 'submitted')->count(),
            // 官方公开展示卷属于公共桶，任何用户/访客都不是它的所有者（不可删除，只可作答）
            'is_owner' => ! (bool) (($paper->meta ?? [])['showcase'] ?? false) && Owner::owns($paper),
            'created_at' => $paper->created_at?->toIso8601String(),
            'latest_submitted' => $submitted ? [
                'id' => $submitted->id,
                'score' => $submitted->score,
                'total_score' => $submitted->total_score,
                'accuracy' => $submitted->total_score > 0 ? round($submitted->score / $submitted->total_score, 4) : 0,
                'correct_count' => $submitted->correct_count,
                'wrong_count' => $submitted->wrong_count,
                'submitted_at' => $submitted->submitted_at?->toIso8601String(),
            ] : null,
            'active_attempt' => $inProgress ? [
                'id' => $inProgress->id,
                'answered' => count($inProgress->progress['answers'] ?? []),
                'started_at' => $inProgress->started_at?->toIso8601String(),
            ] : null,
        ];
    }

    /**
     * 做题页数据（未提交）。
     */
    public static function attemptRunner(Attempt $attempt): array
    {
        $attempt->loadMissing(['paper', 'exam']);
        $paper = $attempt->paper;
        $exam = $attempt->exam;

        $questions = Question::whereIn('id', $paper->question_ids ?? [])
            ->with('knowledgePoints:id,name')
            ->get()
            ->keyBy('id');
        $scoreRule = $paper->score_rule ?: PaperService::SCORE_RULE;

        $list = [];
        foreach ($paper->question_ids ?? [] as $i => $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $list[] = [
                'id' => $q->id,
                'index' => $i + 1,
                'type' => $q->type,
                'difficulty' => (int) $q->difficulty,
                'stem' => $q->stem,
                'options' => $q->options ?? [],
                // 作答中不下发正确答案与解析，避免前端可见；简答题保留参考答案用于交卷时自评
                'reference_answer' => $q->type === 'short' ? $q->reference_answer : null,
                'score' => (float) ($scoreRule[$q->type] ?? 2),
                'kp_names' => $q->knowledgePoints->pluck('name')->values(),
            ];
        }

        return [
            'attempt' => [
                'id' => $attempt->id,
                'paper_id' => $attempt->paper_id,
                'exam_id' => $attempt->exam_id,
                'status' => $attempt->status,
                'started_at' => $attempt->started_at?->toIso8601String(),
                'progress' => $attempt->progress,
            ],
            'paper' => [
                'id' => $paper->id,
                'title' => $paper->title,
                'kind' => $paper->kind,
                'kind_label' => PaperService::KIND_LABELS[$paper->kind] ?? $paper->kind,
                'duration_min' => $paper->duration_min,
                'total_score' => $paper->total_score,
                'pass_score' => $paper->pass_score,
                'question_count' => count($list),
            ],
            'exam' => ['id' => $exam->id, 'name' => $exam->name],
            'questions' => $list,
        ];
    }

    /**
     * 成绩报告数据（已提交）。
     */
    public static function attemptReport(Attempt $attempt): array
    {
        $attempt->loadMissing(['paper', 'exam']);
        $paper = $attempt->paper;
        $exam = $attempt->exam;
        $scoreRule = $paper->score_rule ?: PaperService::SCORE_RULE;

        $questions = Question::whereIn('id', $paper->question_ids ?? [])
            ->with(['knowledgePoints:id,name', 'chapter:id,name'])
            ->get()
            ->keyBy('id');
        $answers = $attempt->answers ?? [];

        $list = [];
        foreach ($paper->question_ids ?? [] as $i => $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $res = $answers[$qid] ?? $answers[(string) $qid] ?? [];
            $list[] = [
                'id' => $q->id,
                'index' => $i + 1,
                'type' => $q->type,
                'difficulty' => (int) $q->difficulty,
                'stem' => $q->stem,
                'options' => $q->options ?? [],
                'answer' => $q->answer ?? [],
                'explanation' => $q->explanation,
                'reference_answer' => $q->reference_answer,
                'score' => (float) ($scoreRule[$q->type] ?? 2),
                'chapter_id' => $q->chapter_id,
                'chapter_name' => $q->chapter?->name,
                'kp_ids' => $q->knowledgePoints->pluck('id')->values(),
                'kp_names' => $q->knowledgePoints->pluck('name')->values(),
                'user_answer' => $res['answer'] ?? [],
                'is_correct' => (bool) ($res['is_correct'] ?? false),
                'answered' => (bool) ($res['answered'] ?? false),
                'earned' => (float) ($res['score'] ?? 0),
                'time_sec' => $res['time_sec'] ?? null,
                'error_type' => $res['error_type'] ?? null,
            ];
        }

        return [
            'attempt' => [
                'id' => $attempt->id,
                'paper_id' => $attempt->paper_id,
                'exam_id' => $attempt->exam_id,
                'status' => $attempt->status,
                'score' => $attempt->score,
                'total_score' => $attempt->total_score,
                'correct_count' => $attempt->correct_count,
                'wrong_count' => $attempt->wrong_count,
                'duration_sec' => $attempt->duration_sec,
                'started_at' => $attempt->started_at?->toIso8601String(),
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                'analysis' => $attempt->analysis,
                'kp_effects' => $attempt->kp_effects ?? [],
                'ai_analysis' => $attempt->ai_analysis,
            ],
            'paper' => [
                'id' => $paper->id,
                'title' => $paper->title,
                'kind' => $paper->kind,
                'kind_label' => PaperService::KIND_LABELS[$paper->kind] ?? $paper->kind,
                'duration_min' => $paper->duration_min,
                'total_score' => $paper->total_score,
                'pass_score' => $paper->pass_score,
                'question_count' => count($list),
            ],
            'exam' => [
                'id' => $exam->id,
                'name' => $exam->name,
                'category' => $exam->category,
                'pass_ratio' => $exam->pass_ratio,
            ],
            'questions' => $list,
        ];
    }
}
