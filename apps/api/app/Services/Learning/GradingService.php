<?php

namespace App\Services\Learning;

use App\Models\Attempt;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Question;
use App\Support\Owner;

class GradingService
{
    public function __construct(
        private MasteryService $mastery,
        private LocalAnalyzer $analyzer,
    ) {}

    /**
     * 判一道题：[是否正确, 得分, 满分]。
     */
    public function gradeQuestion(Question $question, array $userAnswer, ?bool $selfGrade, array $scoreRule): array
    {
        $max = (float) ($scoreRule[$question->type] ?? 2);
        $u = array_values(array_unique(array_filter(array_map(fn ($x) => strtoupper(trim((string) $x)), $userAnswer))));
        $c = array_map(fn ($x) => strtoupper(trim((string) $x)), $question->answer ?? []);
        sort($u);
        sort($c);

        $correct = match ($question->type) {
            'single', 'judge' => count($u) === 1 && $u === $c,
            'multiple' => count($u) > 0 && $u === $c,
            'short' => (bool) $selfGrade,
            default => false,
        };

        return [$correct, $correct ? $max : 0.0, $max];
    }

    /**
     * 交卷：判分 → 更新知识点掌握度与 SRS → 维护错题本 → 生成学情分析。
     */
    public function submit(Attempt $attempt, array $payload): Attempt
    {
        if ($attempt->status !== 'in_progress') {
            throw new \DomainException('该试卷已提交，无需重复交卷。');
        }

        $paper = $attempt->paper;
        $exam = $paper->exam;
        $exam->loadMissing('chapters');

        $questions = Question::whereIn('id', $paper->question_ids)
            ->with(['knowledgePoints', 'chapter'])
            ->get()
            ->keyBy('id');
        $scoreRule = $paper->score_rule ?: PaperService::SCORE_RULE;
        $answersIn = $payload['answers'] ?? [];
        $selfGrades = $payload['selfGrades'] ?? [];
        $existing = Owner::scope(KpState::where('exam_id', $exam->id))->get()->keyBy('knowledge_point_id');

        $results = [];
        $effects = [];
        $scoreSum = 0.0;
        $total = 0.0;
        $correctCount = 0;
        $wrongCount = 0;

        foreach ($paper->question_ids as $index => $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $entry = $answersIn[$qid] ?? $answersIn[(string) $qid] ?? [];
            // 兼容两种提交格式：{ qid: { answer: ["A"], time_sec: 12, flagged: false } } 或 { qid: ["A"] }
            if (is_array($entry) && array_key_exists('answer', $entry)) {
                $ua = $entry['answer'] ?? [];
                $timeSec = isset($entry['time_sec']) && is_numeric($entry['time_sec']) ? (float) $entry['time_sec'] : null;
                $flagged = (bool) ($entry['flagged'] ?? false);
            } elseif (is_array($entry)) {
                $ua = $entry;
                $timeSec = null;
                $flagged = false;
            } else {
                $ua = ($entry === null || $entry === '') ? [] : [$entry];
                $timeSec = null;
                $flagged = false;
            }
            if (! is_array($ua)) {
                $ua = ($ua === null || $ua === '') ? [] : [$ua];
            }
            $ua = array_values(array_filter(array_map(fn ($x) => strtoupper(trim((string) $x)), $ua), fn ($x) => $x !== ''));

            $selfGrade = null;
            if (array_key_exists($qid, $selfGrades)) {
                $selfGrade = (bool) $selfGrades[$qid];
            } elseif (array_key_exists((string) $qid, $selfGrades)) {
                $selfGrade = (bool) $selfGrades[(string) $qid];
            }

            [$isCorrect, $score, $max] = $this->gradeQuestion($q, $ua, $selfGrade, $scoreRule);
            $total += $max;
            if ($isCorrect) {
                $correctCount++;
                $scoreSum += $score;
            } else {
                $wrongCount++;
            }
            $errorType = $isCorrect ? null : $this->analyzer->errorTypeFor($q, $ua, $timeSec);

            foreach ($q->knowledgePoints as $kp) {
                if (! array_key_exists($kp->id, $effects)) {
                    $effects[$kp->id] = [
                        'kp_id' => $kp->id,
                        'name' => $kp->name,
                        'chapter_id' => $kp->chapter_id,
                        'before' => round((float) ($existing->get($kp->id)?->mastery ?? 0), 1),
                    ];
                }
                $state = $this->mastery->record($exam->id, $kp->id, $isCorrect, (int) $q->difficulty, $timeSec);
                $effects[$kp->id]['after'] = $state->mastery;
                $effects[$kp->id]['level'] = $state->level;
            }

            $q->uses = (int) $q->uses + 1;
            $q->last_used_at = now();
            $q->save();

            $results[] = [
                'question_id' => $q->id,
                'index' => $index + 1,
                'type' => $q->type,
                'difficulty' => (int) $q->difficulty,
                'chapter_id' => $q->chapter_id,
                'is_correct' => $isCorrect,
                'score' => $score,
                'max_score' => $max,
                'answer' => $ua,
                'answered' => count($ua) > 0,
                'time_sec' => $timeSec,
                'flagged' => $flagged,
                'error_type' => $errorType,
            ];
        }

        $scoreSum = round($scoreSum, 1);
        $total = round($total, 1);
        $startedAt = $attempt->started_at ?? now();
        $durationSec = max(0, time() - $startedAt->getTimestamp());

        $storedAnswers = [];
        $questionErrors = [];
        foreach ($results as $r) {
            $storedAnswers[(string) $r['question_id']] = [
                'answer' => $r['answer'],
                'time_sec' => $r['time_sec'],
                'flagged' => $r['flagged'],
                'is_correct' => $r['is_correct'],
                'score' => $r['score'],
                'max_score' => $r['max_score'],
                'answered' => $r['answered'],
                'error_type' => $r['error_type'],
            ];
            if (! $r['is_correct'] && $r['error_type']) {
                $questionErrors[(string) $r['question_id']] = $r['error_type'];
            }
        }

        // 错题本维护
        foreach ($results as $r) {
            $mistake = Owner::scope(Mistake::where('exam_id', $exam->id)->where('question_id', $r['question_id']))->first();
            if (! $r['is_correct']) {
                if (! $mistake) {
                    $mistake = Owner::apply(new Mistake(['exam_id' => $exam->id, 'question_id' => $r['question_id'], 'wrong_count' => 0, 'history' => []]));
                }
                $mistake->wrong_count = (int) ($mistake->wrong_count ?? 0) + 1;
                $mistake->last_wrong_at = now();
                $mistake->last_attempt_id = $attempt->id;
                $mistake->status = 'open';
                $mistake->resolve_streak = 0;
                $mistake->resolved_at = null;
                if (! $mistake->error_type) {
                    $mistake->error_type = $r['error_type'];
                }
                $history = is_array($mistake->history) ? $mistake->history : [];
                $history[] = ['at' => now()->toIso8601String(), 'answer' => $r['answer'], 'correct' => false, 'attempt_id' => $attempt->id];
                $mistake->history = array_slice($history, -10);
                $mistake->save();
            } elseif ($mistake && $mistake->status !== 'mastered') {
                $mistake->resolve_streak = (int) ($mistake->resolve_streak ?? 0) + 1;
                $history = is_array($mistake->history) ? $mistake->history : [];
                $history[] = ['at' => now()->toIso8601String(), 'answer' => $r['answer'], 'correct' => true, 'attempt_id' => $attempt->id];
                $mistake->history = array_slice($history, -10);
                if ($mistake->resolve_streak >= 2) {
                    $mistake->status = 'mastered';
                    $mistake->resolved_at = now();
                }
                $mistake->save();
            }
        }

        $analysis = $this->analyzer->analyze($exam, $paper, $results, array_values($effects), $scoreSum, $total, $durationSec);
        $analysis['question_errors'] = $questionErrors;

        $attempt->fill([
            'status' => 'submitted',
            'submitted_at' => now(),
            'duration_sec' => $durationSec,
            'answers' => $storedAnswers,
            'score' => $scoreSum,
            'total_score' => $total,
            'correct_count' => $correctCount,
            'wrong_count' => $wrongCount,
            'kp_effects' => array_values($effects),
            'analysis' => $analysis,
            'progress' => null,
        ]);
        $attempt->save();

        $paper->status = 'done';
        $paper->save();

        return $attempt->fresh(['paper', 'exam']);
    }
}
