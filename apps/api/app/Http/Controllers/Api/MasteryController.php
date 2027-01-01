<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\KpState;
use App\Support\Owner;
use App\Support\Presenter;

class MasteryController extends Controller
{
    public function show(Exam $exam)
    {
        $exam->load(['chapters.kps']);
        $states = Owner::scope(KpState::where('exam_id', $exam->id))->get()->keyBy('knowledge_point_id');
        $now = time();

        $summary = ['total' => 0, 'untouched' => 0, 'weak' => 0, 'learning' => 0, 'familiar' => 0, 'mastered' => 0, 'due' => 0, 'avg' => 0];
        $sumMastery = 0.0;
        $chapters = [];

        foreach ($exam->chapters as $chapter) {
            $kps = [];
            $chSum = 0.0;
            foreach ($chapter->kps as $kp) {
                $state = Presenter::stateArray($states->get($kp->id));
                $level = $state['level'] ?? 'untouched';
                $summary['total']++;
                $summary[$level] = ($summary[$level] ?? 0) + 1;
                $mastery = (float) ($state['mastery'] ?? 0);
                $sumMastery += $mastery;
                $chSum += $mastery;
                if (! empty($state['due'])) {
                    $summary['due']++;
                }
                $kps[] = [
                    'id' => $kp->id,
                    'name' => $kp->name,
                    'summary' => $kp->summary,
                    'importance' => (int) $kp->importance,
                    'state' => $state,
                ];
            }
            $chapters[] = [
                'id' => $chapter->id,
                'name' => $chapter->name,
                'description' => $chapter->description,
                'mastery_avg' => count($chapter->kps) > 0 ? round($chSum / count($chapter->kps), 1) : 0,
                'kps' => $kps,
            ];
        }

        $summary['avg'] = $summary['total'] > 0 ? round($sumMastery / $summary['total'], 1) : 0;

        return [
            'exam' => ['id' => $exam->id, 'name' => $exam->name],
            'summary' => $summary,
            'chapters' => $chapters,
        ];
    }
}
