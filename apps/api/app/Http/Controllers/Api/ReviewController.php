<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\KpState;
use App\Services\Learning\TargetingService;
use App\Support\Owner;

class ReviewController extends Controller
{
    public function show(Exam $exam, TargetingService $targeting)
    {
        $now = time();
        $due = array_map(function ($item) use ($now) {
            $dueAt = $item['due_at'] ?? $now;
            $item['overdue_days'] = max(0, (int) floor(($now - $dueAt) / 86400));

            return $item;
        }, $targeting->due($exam));

        // 未来 7 天排期
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get();
        $kpNames = $exam->knowledgePoints()->pluck('name', 'id');
        $byDate = [];
        foreach ($states as $st) {
            $dueAt = $st->srs['due_at'] ?? null;
            if ($dueAt === null || $dueAt <= $now || $dueAt > $now + 7 * 86400) {
                continue;
            }
            $d = date('Y-m-d', $dueAt);
            $byDate[$d][] = $kpNames[$st->knowledge_point_id] ?? '知识点';
        }
        $upcoming = [];
        for ($i = 0; $i < 7; $i++) {
            $ts = strtotime("+{$i} day");
            $d = date('Y-m-d', $ts);
            $names = $byDate[$d] ?? [];
            $upcoming[] = [
                'date' => $d,
                'label' => $i === 0 ? '今天' : ($i === 1 ? '明天' : date('n/j', $ts)),
                'count' => count($names),
                'kps' => array_slice($names, 0, 5),
            ];
        }

        return [
            'due' => array_values($due),
            'due_count' => count($due),
            'upcoming' => $upcoming,
        ];
    }
}
