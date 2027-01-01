<?php

namespace App\Services\Learning;

use App\Models\Attempt;
use App\Models\ExamInterest;
use App\Models\KpState;
use App\Models\Mistake;
use App\Models\Paper;
use Illuminate\Support\Facades\DB;

/**
 * 把匿名访客（浏览器本地 guest_id）留下的学习记录并入登录账号。
 *
 * 规则：
 *  - attempts：已提交的直接归属到用户；同一份试卷若用户已有进行中的作答，则丢弃访客那份未完成的。
 *  - papers：随作答一起归属；只剩空壳的试卷删除。
 *  - mistakes：同一题双方都有则累加错题次数、合并历史，任一未攻克则保持待攻克。
 *  - kp_states：合并作答证据（recent）后按同一套算法重算掌握度、连续答对与等级；复习排期取最近练习的那份。
 */
class GuestMergeService
{
    public function __construct(private MasteryService $mastery) {}

    public static function validGuestId(?string $guestId): ?string
    {
        $guestId = trim((string) $guestId);

        return preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $guestId) ? $guestId : null;
    }

    /**
     * @return array{attempts: int, papers: int, mistakes: int, kp_states: int, exam_interests: int}
     */
    public function merge(int $userId, ?string $guestId): array
    {
        $guestId = self::validGuestId($guestId);
        $stats = ['attempts' => 0, 'papers' => 0, 'mistakes' => 0, 'kp_states' => 0, 'exam_interests' => 0];
        if ($guestId === null) {
            return $stats;
        }

        DB::transaction(function () use ($userId, $guestId, &$stats) {
            $stats = $this->mergeAttemptsAndPapers($userId, $guestId);
            $stats['mistakes'] = $this->mergeMistakes($userId, $guestId);
            $stats['kp_states'] = $this->mergeKpStates($userId, $guestId);
            $stats['exam_interests'] = $this->mergeExamInterests($userId, $guestId);
        });

        return $stats;
    }

    /** 把游客勾选/点击过的「想学习的考试」并入账号，同一考试合并点击次数并取最近点击时间 */
    private function mergeExamInterests(int $userId, string $guestId): int
    {
        $count = 0;
        $guestRows = ExamInterest::whereNull('user_id')->where('guest_id', $guestId)->orderBy('id')->get();
        foreach ($guestRows as $row) {
            $existing = ExamInterest::where('user_id', $userId)->where('exam_id', $row->exam_id)->first();
            if ($existing) {
                $existing->click_count = (int) $existing->click_count + (int) $row->click_count;
                if ($row->last_clicked_at && (! $existing->last_clicked_at || $row->last_clicked_at->gt($existing->last_clicked_at))) {
                    $existing->last_clicked_at = $row->last_clicked_at;
                }
                $existing->save();
                $row->delete();
            } else {
                $row->user_id = $userId;
                $row->guest_id = null;
                $row->save();
            }
            $count++;
        }

        return $count;
    }

    /**
     * @return array{attempts: int, papers: int, mistakes: int, kp_states: int}
     */
    private function mergeAttemptsAndPapers(int $userId, string $guestId): array
    {
        $stats = ['attempts' => 0, 'papers' => 0, 'mistakes' => 0, 'kp_states' => 0];
        $orphanPaperIds = [];

        $guestAttempts = Attempt::whereNull('user_id')->where('guest_id', $guestId)->orderBy('id')->get();
        foreach ($guestAttempts as $attempt) {
            if ($attempt->status === 'in_progress') {
                $conflict = Attempt::where('user_id', $userId)
                    ->where('status', 'in_progress')
                    ->where('paper_id', $attempt->paper_id)
                    ->exists();
                if ($conflict) {
                    $orphanPaperIds[] = (int) $attempt->paper_id;
                    $attempt->delete();

                    continue;
                }
            }
            $attempt->user_id = $userId;
            $attempt->guest_id = null;
            $attempt->save();
            $stats['attempts']++;
        }

        $guestPapers = Paper::whereNull('user_id')->where('guest_id', $guestId)->orderBy('id')->get();
        foreach ($guestPapers as $paper) {
            if (in_array((int) $paper->id, $orphanPaperIds, true) && ! Attempt::where('paper_id', $paper->id)->exists()) {
                $paper->delete();

                continue;
            }
            $paper->user_id = $userId;
            $paper->guest_id = null;
            $paper->save();
            $stats['papers']++;
        }

        return $stats;
    }

    private function mergeMistakes(int $userId, string $guestId): int
    {
        $count = 0;
        $guestMistakes = Mistake::whereNull('user_id')->where('guest_id', $guestId)->orderBy('id')->get();
        foreach ($guestMistakes as $g) {
            $mine = Mistake::where('user_id', $userId)
                ->where('exam_id', $g->exam_id)
                ->where('question_id', $g->question_id)
                ->first();

            if (! $mine) {
                $g->user_id = $userId;
                $g->guest_id = null;
                $g->save();
                $count++;

                continue;
            }

            $mine->wrong_count = (int) $mine->wrong_count + (int) $g->wrong_count;
            $history = array_merge(is_array($mine->history) ? $mine->history : [], is_array($g->history) ? $g->history : []);
            usort($history, fn ($a, $b) => strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? '')));
            $mine->history = array_slice($history, -10);

            if ($g->last_wrong_at && (! $mine->last_wrong_at || $g->last_wrong_at->gt($mine->last_wrong_at))) {
                $mine->last_wrong_at = $g->last_wrong_at;
                $mine->last_attempt_id = $g->last_attempt_id;
            }
            if (! $mine->error_type) {
                $mine->error_type = $g->error_type;
            }
            if (! $mine->note && $g->note) {
                $mine->note = $g->note;
            }

            $bothMastered = $mine->status === 'mastered' && $g->status === 'mastered';
            if ($bothMastered) {
                $mine->resolve_streak = max((int) $mine->resolve_streak, (int) $g->resolve_streak);
                $mine->resolved_at = $mine->resolved_at ?? $g->resolved_at ?? now();
            } else {
                $mine->status = 'open';
                $mine->resolve_streak = min((int) $mine->resolve_streak, (int) $g->resolve_streak);
                $mine->resolved_at = null;
            }
            $mine->save();
            $g->delete();
            $count++;
        }

        return $count;
    }

    private function mergeKpStates(int $userId, string $guestId): int
    {
        $count = 0;
        $guestStates = KpState::whereNull('user_id')->where('guest_id', $guestId)->orderBy('id')->get();
        foreach ($guestStates as $g) {
            $mine = KpState::where('user_id', $userId)
                ->where('exam_id', $g->exam_id)
                ->where('knowledge_point_id', $g->knowledge_point_id)
                ->first();

            if (! $mine) {
                $g->user_id = $userId;
                $g->guest_id = null;
                $g->save();
                $count++;

                continue;
            }

            $mineRecent = is_array($mine->recent) ? $mine->recent : [];
            $gRecent = is_array($g->recent) ? $g->recent : [];
            $recent = array_merge($mineRecent, $gRecent);
            usort($recent, fn ($a, $b) => ((int) ($a['t'] ?? 0)) <=> ((int) ($b['t'] ?? 0)));
            $recent = array_slice($recent, -24);

            $attempts = (int) $mine->attempts + (int) $g->attempts;
            $correct = (int) $mine->correct + (int) $g->correct;
            $streak = 0;
            for ($i = count($recent) - 1; $i >= 0; $i--) {
                if (! empty($recent[$i]['c'])) {
                    $streak++;
                } else {
                    break;
                }
            }
            $mastery = round($this->mastery->computeMastery($recent), 1);

            $mine->recent = $recent;
            $mine->attempts = $attempts;
            $mine->correct = $correct;
            $mine->correct_streak = $streak;
            $mine->mastery = $mastery;
            $mine->level = $this->mastery->level($attempts, $mastery, $streak);

            // 间隔重复排期取最近一次练习的那份状态
            $mineTime = $mine->last_practiced_at?->getTimestamp() ?? 0;
            $gTime = $g->last_practiced_at?->getTimestamp() ?? 0;
            if ($gTime > $mineTime) {
                $mine->srs = $g->srs;
                $mine->last_practiced_at = $g->last_practiced_at;
            }
            $mine->save();
            $g->delete();
            $count++;
        }

        return $count;
    }
}
