<?php

namespace Database\Seeders;

use App\Models\Attempt;
use App\Models\Exam;
use App\Models\ExamInterest;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use App\Services\Learning\AttemptService;
use App\Services\Learning\GradingService;
use App\Services\Learning\PaperService;
use App\Support\Owner;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;

/**
 * 生成一组示例学习记录（3 次历史作答 + 1 张待作答的靶向卷），
 * 让 demo 打开即有掌握度、错题、复习排期与趋势可看。可在「设置」中重置。
 */
class DemoActivitySeeder extends Seeder
{
    public function run(): void
    {
        $exam = Exam::where('name', '系统集成项目管理工程师')->first();
        if (! $exam) {
            return;
        }

        // 演示记录归属演示账号（demo@zhikao.local），新访客 / 新注册用户从干净状态开始
        $demo = User::where('email', env('DEMO_EMAIL', 'demo@zhikao.local'))->first();
        if (! $demo) {
            return;
        }
        app(OwnerContext::class)->actingAs($demo);
        ExamInterest::firstOrCreate(
            array_merge(Owner::context()->attributes(), ['exam_id' => $exam->id]),
            ['click_count' => 1, 'last_clicked_at' => now()],
        );
        if (Attempt::where('exam_id', $exam->id)->exists()) {
            return;
        }

        $papers = app(PaperService::class);
        $attempts = app(AttemptService::class);
        $grading = app(GradingService::class);

        // 1) 4 天前：摸底诊断卷
        $counts1 = $papers->defaultCounts('diagnostic');
        $qs1 = $papers->orderQuestions($exam, $papers->pickFromBank($exam, $counts1, ['difficulty' => 'balanced']), $counts1);
        $paper1 = $papers->createPaper($exam, 'diagnostic', $qs1, '摸底诊断卷 · 示例作答', 25, ['source' => 'bank', 'requested_counts' => $counts1, 'showcase' => true]);
        $this->doAttempt($paper1, $attempts, $grading, seed: 11, accuracy: 62, daysAgo: 4, durationSec: 1268, allowBlank: true);

        // 2) 2 天前：靶向强化卷（依据第一次的薄弱点自动生成）
        $weak = app(\App\Services\Learning\TargetingService::class)->priorities($exam, 8);
        $weights = app(\App\Services\Learning\TargetingService::class)->weightMap($weak);
        $counts2 = ['single' => 8, 'multiple' => 2, 'judge' => 1, 'short' => 0];
        $qs2 = $papers->orderQuestions($exam, $papers->pickFromBank($exam, $counts2, [
            'kp_ids' => array_column($weak, 'kp_id'),
            'kp_weights' => $weights,
            'focus_preferred' => true,
            'mistake_ids' => Mistake::where('exam_id', $exam->id)->where('status', 'open')->pluck('question_id')->all(),
            'recent_ids' => $papers->recentQuestionIds($exam),
            'difficulty' => 'balanced',
        ]), $counts2);
        $paper2 = $papers->createPaper($exam, 'targeted', $qs2, '靶向强化卷 · 示例作答', 20, ['source' => 'bank', 'requested_counts' => $counts2, 'target_kp_ids' => array_column($weak, 'kp_id')]);
        $this->doAttempt($paper2, $attempts, $grading, seed: 23, accuracy: 72, daysAgo: 2, durationSec: 864, allowBlank: false);

        // 3) 今天：标准模拟卷
        $counts3 = ['single' => 22, 'multiple' => 4, 'judge' => 4, 'short' => 0];
        $qs3 = $papers->orderQuestions($exam, $papers->pickFromBank($exam, $counts3, [
            'recent_ids' => $papers->recentQuestionIds($exam),
            'difficulty' => 'balanced',
        ]), $counts3);
        $paper3 = $papers->createPaper($exam, 'standard', $qs3, '标准模拟卷 · 示例作答', 45, ['source' => 'bank', 'requested_counts' => $counts3, 'showcase' => true]);
        $this->doAttempt($paper3, $attempts, $grading, seed: 53, accuracy: 82, daysAgo: 0, durationSec: 1935, allowBlank: false);

        // 3.5) 预置一份全真模拟卷（未作答），首页「热门试卷」可直接开考
        $countsMock = $papers->defaultCounts('mock');
        $qsMock = $papers->orderQuestions($exam, $papers->pickFromBank($exam, $countsMock, [
            'recent_ids' => $papers->recentQuestionIds($exam),
            'difficulty' => 'balanced',
        ]), $countsMock);
        if ($qsMock->isNotEmpty()) {
            $paperMock = $papers->createPaper($exam, 'mock', $qsMock, '全真模拟卷 · 考前冲刺', 50, ['source' => 'bank', 'requested_counts' => $countsMock, 'showcase' => true]);
            $paperMock->created_at = now()->subHour();
            $paperMock->save();
        }

        // 4) 留一张待作答的靶向卷：下次点开就能直接练
        $weak2 = app(\App\Services\Learning\TargetingService::class)->priorities($exam, 8);
        $weights2 = app(\App\Services\Learning\TargetingService::class)->weightMap($weak2);
        $counts4 = ['single' => 10, 'multiple' => 2, 'judge' => 2, 'short' => 0];
        $qs4 = $papers->orderQuestions($exam, $papers->pickFromBank($exam, $counts4, [
            'kp_ids' => array_column($weak2, 'kp_id'),
            'kp_weights' => $weights2,
            'focus_preferred' => true,
            'mistake_ids' => Mistake::where('exam_id', $exam->id)->where('status', 'open')->pluck('question_id')->all(),
            'recent_ids' => $papers->recentQuestionIds($exam),
        ]), $counts4);
        if ($qs4->isNotEmpty()) {
            $paper4 = $papers->createPaper($exam, 'targeted', $qs4, '靶向强化卷 · 待完成', 20, ['source' => 'bank', 'requested_counts' => $counts4, 'target_kp_ids' => array_column($weak2, 'kp_id')]);
            $paper4->created_at = now()->subMinutes(20);
            $paper4->save();

            // 已经做了一部分但还没交卷：首页会提示「继续作答」，做题页能恢复已选答案与标记
            $pending = $attempts->start($paper4);
            $q4 = Question::whereIn('id', $paper4->question_ids)->get()->keyBy('id');
            $pAnswers = [];
            $pFlagged = [];
            $pTime = [];
            $i4 = 0;
            foreach ($paper4->question_ids as $qid) {
                $q = $q4->get((int) $qid);
                if (! $q) {
                    continue;
                }
                $i4++;
                if ($i4 <= 5) {
                    $h = crc32('pending-'.$qid);
                    $keys = array_column($q->options ?? [], 'key');
                    $right = $q->answer ?? [];
                    if ($q->type === 'multiple') {
                        $pick = count($right) > 1 ? array_slice($right, 0, count($right) - 1) : $right;
                    } else {
                        $wrongKeys = array_values(array_diff($keys, $right));
                        $pick = ($h % 100) < 62 ? $right : (empty($wrongKeys) ? $right : [$wrongKeys[$h % count($wrongKeys)]]);
                    }
                    if (! empty($pick)) {
                        $pAnswers[(string) $qid] = array_values($pick);
                    }
                    $pTime[(string) $qid] = 22 + ($h % 38);
                }
                if ($i4 === 7) {
                    $pFlagged[(string) $qid] = true;
                }
            }
            $attempts->saveProgress($pending, [
                'answers' => $pAnswers,
                'flagged' => $pFlagged,
                'time_by_q' => $pTime,
                'current' => 5,
            ]);
            $pending->started_at = now()->subMinutes(6);
            $pending->created_at = now()->subMinutes(6);
            $pending->save();
        }

        // 让部分薄弱 / 巩固中的知识点处于「已到期」状态，便于演示今日复习
        $states = KpState::where('exam_id', $exam->id)->get();
        foreach ($states as $st) {
            $dueNow = $st->level === 'weak' || ($st->level === 'learning' && $st->id % 2 === 0);
            if ($dueNow) {
                $srs = $st->srs ?? [];
                $srs['due_at'] = time() - ((($st->id % 5) + 1) * 3600);
                $st->srs = $srs;
                $st->save();
            }
        }

        app(OwnerContext::class)->reset();
    }

    private function doAttempt(Paper $paper, AttemptService $attempts, GradingService $grading, int $seed, int $accuracy, int $daysAgo, int $durationSec, bool $allowBlank): void
    {
        $attempt = $attempts->start($paper);
        $questions = Question::whereIn('id', $paper->question_ids)->get()->keyBy('id');
        $answers = [];
        $selfGrades = [];
        $idx = 0;

        foreach ($paper->question_ids as $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $idx++;
            $h = crc32($paper->id.'-'.$qid.'-'.$seed);
            $correct = ($h % 100) < $accuracy;
            $blank = $allowBlank && ($idx % 9 === 4);
            $answer = [];

            if (! $blank) {
                if ($correct) {
                    $answer = $q->answer ?? [];
                } else {
                    $keys = array_column($q->options ?? [], 'key');
                    if ($q->type === 'multiple') {
                        // 漏选 / 错选
                        $right = $q->answer ?? [];
                        $answer = count($right) > 1 ? array_slice($right, 0, count($right) - 1) : array_values(array_diff($keys, $right));
                    } else {
                        $wrongKeys = array_values(array_diff($keys, $q->answer ?? []));
                        $answer = ! empty($wrongKeys) ? [$wrongKeys[$h % count($wrongKeys)]] : [];
                    }
                }
            }
            $answers[(string) $qid] = [
                'answer' => $answer,
                'time_sec' => 18 + ($h % 52),
                'flagged' => $idx % 11 === 0,
            ];
        }

        $attempt = $grading->submit($attempt, ['answers' => $answers, 'selfGrades' => $selfGrades]);

        $submittedAt = $daysAgo === 0 ? now()->subHours(2) : now()->subDays($daysAgo)->setTime(20, 30);
        $attempt->submitted_at = $submittedAt;
        $attempt->started_at = $submittedAt->copy()->subSeconds($durationSec);
        $attempt->duration_sec = $durationSec;
        $attempt->created_at = $attempt->started_at;
        $attempt->save();

        $paper->created_at = $attempt->started_at;
        $paper->save();
    }
}
