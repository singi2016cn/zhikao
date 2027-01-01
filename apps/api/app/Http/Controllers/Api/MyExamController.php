<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamInterest;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 我的学习清单：记录用户点击「开始学习」的考试，工作台只展示清单里的考试。
 */
class MyExamController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Owner::scope(ExamInterest::query())
            ->with('exam')
            ->orderByDesc('last_clicked_at')
            ->orderByDesc('id')
            ->get();

        $exams = [];
        foreach ($rows as $row) {
            if (! $row->exam) {
                continue;
            }
            $exams[] = array_merge(Presenter::examSummary($row->exam), [
                'last_clicked_at' => $row->last_clicked_at?->toIso8601String(),
                'click_count' => (int) $row->click_count,
            ]);
        }

        return response()->json(['exams' => $exams]);
    }

    /** 记录一次「开始学习」点击：首次点击加入学习清单，再次点击累加次数并刷新时间 */
    public function click(Request $request, Exam $exam): JsonResponse
    {
        $query = Owner::scope(ExamInterest::where('exam_id', $exam->id));
        $row = $query->first();

        if ($row) {
            $row->click_count = (int) $row->click_count + 1;
            $row->last_clicked_at = now();
            $row->save();
            $created = false;
        } else {
            $row = ExamInterest::create(array_merge(Owner::context()->attributes(), [
                'exam_id' => $exam->id,
                'click_count' => 1,
                'last_clicked_at' => now(),
            ]));
            $created = true;
        }

        return response()->json([
            'ok' => true,
            'created' => $created,
            'exam' => Presenter::examSummary($exam),
        ], $created ? 201 : 200);
    }

    public function destroy(Exam $exam): JsonResponse
    {
        Owner::scope(ExamInterest::where('exam_id', $exam->id))->delete();

        return response()->json(['ok' => true]);
    }
}
