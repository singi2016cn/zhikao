<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Support\Directory;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;

/**
 * 前台首页：展示考试类型与热门试卷，不暴露任何管理端配置。
 */
class HomeController extends Controller
{
    public function show(): JsonResponse
    {
        // 考试按《国家职业资格目录》的报考热度排序（未关联目录的考试排最后，再按创建顺序）
        $exams = Exam::query()
            ->leftJoin('directory_items', 'directory_items.id', '=', 'exams.directory_item_id')
            ->orderByRaw('directory_items.popularity IS NULL')
            ->orderBy('directory_items.popularity')
            ->orderBy('exams.id')
            ->select('exams.*')
            ->get();

        $rankByItem = DirectoryItem::query()->pluck('popularity', 'id');
        $examRank = [];
        foreach ($exams as $exam) {
            $examRank[$exam->id] = $exam->directory_item_id ? (int) ($rankByItem[$exam->directory_item_id] ?? 999) : 999;
        }

        // 热门试卷 = 管理端 / 演示数据标记为 showcase 的公开卷；用户自己组的卷只出现在其个人中心
        $showcasePapers = Paper::query()
            ->with([
                'exam:id,name,category,short_name',
                'attempts' => fn ($q) => Owner::scope($q),
            ])
            ->whereIn('kind', ['mock', 'standard', 'diagnostic'])
            ->whereRaw("(meta->>'showcase')::boolean IS TRUE")
            ->withCount(['attempts as submitted_count' => fn ($q) => $q->where('status', 'submitted')])
            ->orderByDesc('submitted_count')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));

        // 每场考试只取一份最热的展示卷（避免被同一场考试刷屏），再按考试热度排序，最多 6 份
        $hotPapers = $showcasePapers
            ->groupBy('exam_id')
            ->map(fn ($group) => $group->first())
            ->sort(fn (Paper $a, Paper $b) => [$examRank[$a->exam_id] ?? 999, -$a->id] <=> [$examRank[$b->exam_id] ?? 999, -$b->id])
            ->take(6)
            ->values();

        return response()->json([
            'exams' => $exams->map(fn (Exam $e) => Presenter::examSummary($e))->values(),
            'hot_papers' => $hotPapers->map(function (Paper $paper) {
                $summary = Presenter::paperSummary($paper);
                $summary['hot_score'] = (int) ($paper->submitted_count ?? 0);
                $summary['exam'] = [
                    'id' => $paper->exam?->id,
                    'name' => $paper->exam?->name,
                    'short_name' => $paper->exam?->short_name,
                    'category' => $paper->exam?->category,
                ];

                return $summary;
            })->values(),
            'stats' => [
                'exams' => $exams->count(),
                'kps' => KnowledgePoint::query()->count(),
                'questions' => Question::query()->count(),
            ],
            // 《国家职业资格目录》全量分类（73 项），前台按大类 / 资格类别浏览
            'directory' => Directory::payload(),
        ]);
    }
}
