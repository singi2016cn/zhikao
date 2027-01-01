<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Exam;
use App\Models\KpState;
use App\Models\Mistake;
use App\Services\Ai\AiClient;
use App\Services\Learning\PaperService;
use App\Services\Learning\TargetingService;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, TargetingService $targeting)
    {
        $examId = $request->query('exam_id');
        $exam = $examId ? Exam::find((int) $examId) : Exam::orderBy('id')->first();
        if (! $exam) {
            return ['exam' => null];
        }
        $exam->load(['chapters.kps']);
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get()->keyBy('knowledge_point_id');

        $totalKps = 0;
        $sum = 0.0;
        $levels = ['untouched' => 0, 'weak' => 0, 'learning' => 0, 'familiar' => 0, 'mastered' => 0];
        $dueCount = 0;
        foreach ($exam->chapters as $chapter) {
            foreach ($chapter->kps as $kp) {
                $totalKps++;
                $st = $states->get($kp->id);
                $sum += (float) ($st?->mastery ?? 0);
                $level = $st?->level ?? 'untouched';
                $levels[$level] = ($levels[$level] ?? 0) + 1;
                $dueAt = $st?->srs['due_at'] ?? null;
                if ($dueAt !== null && $dueAt <= time()) {
                    $dueCount++;
                }
            }
        }

        $openMistakes = Owner::scope(Mistake::where('exam_id', $exam->id)->where('status', 'open'))->count();
        $totalMistakes = Owner::scope(Mistake::where('exam_id', $exam->id))->count();

        $submitted = Owner::scope(Attempt::where('exam_id', $exam->id)->where('status', 'submitted'))
            ->with('paper:id,title,kind')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        $todayQuestions = 0;
        $totalQuestions = 0;
        $todayPapers = 0;
        $todayKinds = [];
        $todayScore = 0;
        $todayTotalScore = 0;
        $dates = [];
        foreach ($submitted as $attempt) {
            $cnt = count($attempt->answers ?? []);
            $totalQuestions += $cnt;
            if ($attempt->submitted_at && $attempt->submitted_at->isToday()) {
                $todayQuestions += $cnt;
                $todayPapers++;
                $kind = $attempt->paper?->kind;
                if ($kind && ! in_array($kind, $todayKinds, true)) {
                    $todayKinds[] = $kind;
                }
                $todayScore += (int) $attempt->score;
                $todayTotalScore += (int) $attempt->total_score;
            }
            if ($attempt->submitted_at) {
                $dates[$attempt->submitted_at->format('Y-m-d')] = true;
            }
        }

        $streak = 0;
        $cursor = now();
        if (! isset($dates[$cursor->format('Y-m-d')])) {
            $cursor = $cursor->copy()->subDay();
        }
        while (isset($dates[$cursor->format('Y-m-d')])) {
            $streak++;
            $cursor = $cursor->copy()->subDay();
        }

        $trend = $submitted->take(8)->reverse()->values()->map(fn ($a) => [
            'attempt_id' => $a->id,
            'label' => $a->submitted_at?->format('n/j'),
            'accuracy' => $a->total_score > 0 ? round($a->score / $a->total_score * 100) : 0,
            'score' => $a->score,
            'total_score' => $a->total_score,
        ])->all();

        $recent = $submitted->take(5)->map(fn ($a) => [
            'attempt_id' => $a->id,
            'paper_id' => $a->paper_id,
            'paper_title' => $a->paper?->title ?? '试卷',
            'kind' => $a->paper?->kind,
            'kind_label' => PaperService::KIND_LABELS[$a->paper?->kind] ?? '练习',
            'score' => $a->score,
            'total_score' => $a->total_score,
            'accuracy' => $a->total_score > 0 ? round($a->score / $a->total_score, 4) : 0,
            'submitted_at' => $a->submitted_at?->toIso8601String(),
        ])->all();

        $active = Owner::scope(Attempt::where('exam_id', $exam->id)->where('status', 'in_progress'))
            ->with('paper:id,title,kind,question_ids')
            ->orderByDesc('id')
            ->first();
        $activeData = null;
        if ($active && $active->paper) {
            $activeData = [
                'attempt_id' => $active->id,
                'paper_id' => $active->paper_id,
                'paper_title' => $active->paper->title,
                'kind' => $active->paper->kind,
                'kind_label' => PaperService::KIND_LABELS[$active->paper->kind] ?? '练习',
                'answered' => count($active->progress['answers'] ?? []),
                'question_count' => count($active->paper->question_ids ?? []),
                'started_at' => $active->started_at?->toIso8601String(),
            ];
        }

        return [
            'exam' => Presenter::examSummary($exam),
            'mastery' => [
                'avg' => $totalKps > 0 ? round($sum / $totalKps, 1) : 0.0,
                'total' => $totalKps,
                'levels' => $levels,
            ],
            'due_count' => $dueCount,
            'mistakes' => ['open' => $openMistakes, 'total' => $totalMistakes],
            'today' => [
                'questions' => $todayQuestions,
                'papers' => $todayPapers,
                'kinds' => $todayKinds,
                'accuracy' => $todayTotalScore > 0 ? round($todayScore / $todayTotalScore * 100) : null,
            ],
            'total_questions' => $totalQuestions,
            'attempts_count' => $submitted->count(),
            'streak' => $streak,
            'weak_kps' => $targeting->priorities($exam, 5),
            'trend' => $trend,
            'recent_attempts' => $recent,
            'active' => $activeData,
            'ai_configured' => AiClient::isConfigured(),
        ];
    }
}
