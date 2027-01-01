<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\KpState;
use App\Models\Mistake;
use App\Services\Learning\TargetingService;
use App\Support\Owner;
use Illuminate\Http\Request;

class MistakeController extends Controller
{
    public function index(Exam $exam)
    {
        $mistakes = Owner::scope(Mistake::where('exam_id', $exam->id))
            ->with(['question.knowledgePoints:id,name', 'question.chapter:id,name'])
            ->orderByDesc('last_wrong_at')
            ->orderByDesc('id')
            ->get();

        $list = $mistakes->map(function ($m) {
            $q = $m->question;

            return [
                'id' => $m->id,
                'question_id' => $m->question_id,
                'wrong_count' => (int) $m->wrong_count,
                'status' => $m->status,
                'resolve_streak' => (int) $m->resolve_streak,
                'error_type' => $m->error_type,
                'error_type_label' => $m->error_type ? (\App\Services\Learning\LocalAnalyzer::ERROR_TYPES[$m->error_type] ?? $m->error_type) : null,
                'note' => $m->note,
                'last_wrong_at' => $m->last_wrong_at?->toIso8601String(),
                'resolved_at' => $m->resolved_at?->toIso8601String(),
                'history' => array_slice($m->history ?? [], -3),
                'question' => $q ? [
                    'id' => $q->id,
                    'type' => $q->type,
                    'difficulty' => (int) $q->difficulty,
                    'stem' => $q->stem,
                    'options' => $q->options ?? [],
                    'answer' => $q->answer ?? [],
                    'explanation' => $q->explanation,
                    'reference_answer' => $q->reference_answer,
                    'chapter_id' => $q->chapter_id,
                    'chapter_name' => $q->chapter?->name,
                    'kp_ids' => $q->knowledgePoints->pluck('id')->values(),
                    'kp_names' => $q->knowledgePoints->pluck('name')->values(),
                ] : null,
            ];
        })->values();

        return [
            'mistakes' => $list,
            'stats' => [
                'total' => $mistakes->count(),
                'open' => $mistakes->where('status', 'open')->count(),
                'mastered' => $mistakes->where('status', 'mastered')->count(),
                'wrong_total' => (int) $mistakes->sum('wrong_count'),
            ],
        ];
    }

    public function update(Request $request, Mistake $mistake)
    {
        Owner::ensure($mistake);
        $data = $request->validate([
            'note' => 'sometimes|nullable|string|max:1000',
            'error_type' => 'sometimes|nullable|in:concept,memory,careless,calc,blindspot,method',
            'status' => 'sometimes|in:open,mastered',
        ]);

        if (array_key_exists('note', $data)) {
            $mistake->note = $data['note'];
        }
        if (array_key_exists('error_type', $data)) {
            $mistake->error_type = $data['error_type'];
        }
        if (isset($data['status'])) {
            $mistake->status = $data['status'];
            if ($data['status'] === 'mastered') {
                $mistake->resolved_at = now();
                $mistake->resolve_streak = max(2, (int) $mistake->resolve_streak);
            } else {
                $mistake->resolved_at = null;
                $mistake->resolve_streak = 0;
            }
        }
        $mistake->save();

        return ['ok' => true];
    }

    public function destroy(Mistake $mistake)
    {
        Owner::ensure($mistake);
        $mistake->delete();

        return ['ok' => true];
    }
}
