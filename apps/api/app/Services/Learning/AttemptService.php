<?php

namespace App\Services\Learning;

use App\Models\Attempt;
use App\Models\Paper;
use App\Support\Owner;

class AttemptService
{
    /**
     * 开始作答：已有进行中的 attempt 则续答，否则新建一次作答（归属当前用户或访客）。
     */
    public function start(Paper $paper): Attempt
    {
        $existing = Owner::scope(
            Attempt::where('paper_id', $paper->id)->where('status', 'in_progress')
        )->orderByDesc('id')->first();
        if ($existing) {
            return $existing;
        }

        $attempt = Attempt::create(array_merge([
            'paper_id' => $paper->id,
            'exam_id' => $paper->exam_id,
            'status' => 'in_progress',
            'started_at' => now(),
            'total_score' => $paper->total_score,
        ], Owner::context()->attributes()));

        $paper->status = 'in_progress';
        $paper->save();

        return $attempt;
    }

    public function saveProgress(Attempt $attempt, array $progress): void
    {
        if ($attempt->status !== 'in_progress') {
            return;
        }
        $attempt->progress = [
            'answers' => $progress['answers'] ?? [],
            'flagged' => $progress['flagged'] ?? [],
            'time_by_q' => $progress['time_by_q'] ?? [],
            'current' => (int) ($progress['current'] ?? 0),
            'saved_at' => now()->toIso8601String(),
        ];
        $attempt->save();
    }
}
