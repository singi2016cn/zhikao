<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\Attempt;
use App\Models\KpState;
use App\Models\Paper;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamController extends Controller
{
    public function index()
    {
        $exams = Exam::query()
            ->leftJoin('directory_items', 'directory_items.id', '=', 'exams.directory_item_id')
            ->orderByRaw('directory_items.popularity IS NULL')
            ->orderBy('directory_items.popularity')
            ->orderBy('exams.id')
            ->select('exams.*')
            ->get();

        return ['exams' => $exams->map(fn ($e) => Presenter::examSummary($e))->values()];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|string|max:60',
            'short_name' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:1000',
            'exam_date' => 'nullable|date_format:Y-m-d',
            'duration_min' => 'nullable|integer|min:10|max:600',
            'pass_ratio' => 'nullable|numeric|min:0.2|max:1',
            'color' => 'nullable|string|max:24',
            'source' => 'nullable|in:builtin,ai,manual',
            'chapters' => 'required|array|min:1|max:40',
            'chapters.*.name' => 'required|string|max:150',
            'chapters.*.description' => 'nullable|string|max:600',
            'chapters.*.kps' => 'required|array|min:1|max:20',
            'chapters.*.kps.*.name' => 'required|string|max:100',
            'chapters.*.kps.*.summary' => 'nullable|string|max:300',
            'chapters.*.kps.*.importance' => 'nullable|integer|min:1|max:3',
        ]);

        $exam = DB::transaction(function () use ($data) {
            $exam = Exam::create([
                'name' => $data['name'],
                'category' => $data['category'] ?? '职业资格考试',
                'short_name' => $data['short_name'] ?? null,
                'description' => $data['description'] ?? null,
                'exam_date' => $data['exam_date'] ?? null,
                'duration_min' => $data['duration_min'] ?? 120,
                'pass_ratio' => $data['pass_ratio'] ?? 0.6,
                'color' => $data['color'] ?? 'vermilion',
                'source' => $data['source'] ?? 'manual',
            ]);
            foreach ($data['chapters'] as $ci => $ch) {
                $chapter = $exam->chapters()->create([
                    'name' => $ch['name'],
                    'description' => $ch['description'] ?? null,
                    'position' => $ci,
                ]);
                foreach ($ch['kps'] as $ki => $kp) {
                    $chapter->kps()->create([
                        'exam_id' => $exam->id,
                        'name' => $kp['name'],
                        'summary' => $kp['summary'] ?? null,
                        'importance' => $kp['importance'] ?? 2,
                        'position' => $ki,
                    ]);
                }
            }

            return $exam;
        });

        return response()->json(['exam' => Presenter::examDetail($exam->fresh())], 201);
    }

    public function show(Request $request, Exam $exam)
    {
        $year = $request->query('year');
        $year = is_numeric($year) ? (int) $year : null;

        return ['exam' => Presenter::examDetail($exam, $year)];
    }

    public function update(Request $request, Exam $exam)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'category' => 'sometimes|nullable|string|max:60',
            'short_name' => 'sometimes|nullable|string|max:30',
            'description' => 'sometimes|nullable|string|max:1000',
            'exam_date' => 'sometimes|nullable|date_format:Y-m-d',
            'duration_min' => 'sometimes|integer|min:10|max:600',
            'pass_ratio' => 'sometimes|numeric|min:0.2|max:1',
            'color' => 'sometimes|nullable|string|max:24',
        ]);
        $exam->fill($data);
        $exam->save();

        return ['exam' => Presenter::examDetail($exam->fresh())];
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return ['ok' => true];
    }

    /**
     * 重置某考试的作答 / 错题 / 掌握度 / 试卷记录（保留大纲与题库）。
     */
    public function resetProgress(Exam $exam)
    {
        DB::transaction(function () use ($exam) {
            // 只清空当前归属者（登录用户或本浏览器访客）自己的学习记录
            Owner::scope(Attempt::where('exam_id', $exam->id))->delete();
            Owner::scope(Paper::where('exam_id', $exam->id))->delete();
            Owner::scope(Mistake::where('exam_id', $exam->id))->delete();
            Owner::scope(KpState::where('exam_id', $exam->id))->delete();
        });

        return ['ok' => true];
    }
}
