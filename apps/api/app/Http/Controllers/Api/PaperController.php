<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Exam;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Ai\PromptBuilder;
use App\Services\Ai\QuestionGenService;
use App\Services\Learning\PaperService;
use App\Services\Learning\TargetingService;
use App\Support\Owner;
use App\Support\Presenter;
use Illuminate\Http\Request;

class PaperController extends Controller
{
    public function __construct(
        private PaperService $papers,
        private TargetingService $targeting,
        private QuestionGenService $gen,
        private PromptBuilder $prompts,
    ) {}

    public function index(Request $request, Exam $exam)
    {
        $year = $request->query('year');
        $year = is_numeric($year) ? (int) $year : null;

        // 试卷记录 = 自己组过的卷 + 自己作答过的公开卷（如首页热门卷）+ 官方公开的展示卷（所有访客都能看到并开始作答）
        $attemptedIds = Owner::scope(Attempt::where('exam_id', $exam->id))->select('paper_id');
        $own = Paper::where('exam_id', $exam->id)
            ->when($year !== null, fn ($q) => $q->where('year', $year))
            ->where(function ($q) use ($attemptedIds) {
                Owner::scope($q);
                $q->orWhereIn('id', $attemptedIds);
            })
            ->with(['attempts' => fn ($q) => Owner::scope($q)])
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        $ownIds = $own->pluck('id')->all();
        $official = Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->whereIn('kind', ['mock', 'standard', 'diagnostic'])
            ->when($year !== null, fn ($q) => $q->where('year', $year))
            ->with(['attempts' => fn ($q) => Owner::scope($q)])
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false) && ! in_array($p->id, $ownIds, true));

        $papers = $own->concat($official)->sortByDesc('id')->take(80)->values();

        return ['papers' => $papers->map(fn ($p) => Presenter::paperSummary($p))->values()];
    }

    public function show(Paper $paper)
    {
        $questions = Question::whereIn('id', $paper->question_ids ?? [])->with('knowledgePoints:id,name')->get()->keyBy('id');
        $rule = $paper->score_rule ?: PaperService::SCORE_RULE;
        $list = [];
        foreach ($paper->question_ids ?? [] as $i => $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $list[] = [
                'id' => $q->id,
                'index' => $i + 1,
                'type' => $q->type,
                'difficulty' => (int) $q->difficulty,
                'stem' => $q->stem,
                'options' => $q->options ?? [],
                'score' => (float) ($rule[$q->type] ?? 2),
                'kp_names' => $q->knowledgePoints->pluck('name')->values(),
            ];
        }

        return ['paper' => Presenter::paperSummary($paper), 'questions' => $list];
    }

    public function destroy(Paper $paper)
    {
        if ((bool) (($paper->meta ?? [])['showcase'] ?? false)) {
            abort(403, '官方展示卷不可删除。');
        }
        Owner::ensure($paper);
        $paper->delete();

        return ['ok' => true];
    }

    /**
     * 组卷（题库 / 题库+AI / AI 全新）。
     */
    public function store(Request $request, Exam $exam)
    {
        $data = $request->validate($this->rules());

        $paper = $this->createPaper($exam, $data);

        return response()->json(['paper' => Presenter::paperSummary($paper->fresh('attempts'))], 201);
    }

    /**
     * 手动模式：action=prompt 返回整卷提示词；action=import 解析粘贴的 AI 题目并生成试卷。
     */
    public function ai(Request $request, Exam $exam)
    {
        $data = $request->validate(array_merge($this->rules(false), [
            'action' => 'required|in:prompt,import',
            'text' => 'nullable|string',
        ]));
        $kind = $data['kind'];
        $counts = $this->resolveCounts($kind, $data['counts'] ?? null);
        $difficulty = $data['difficulty'] ?? 'balanced';

        if ($kind === 'chapter' && empty($data['chapter_ids']) && empty($data['kp_ids'])) {
            return response()->json(['message' => '章节练习需要先选择章节或知识点范围。'], 422);
        }
        if (array_sum($counts) <= 0) {
            return response()->json(['message' => '题目数量不能为 0，请至少保留一种题型。'], 422);
        }

        [$preferred, $kpWeights, $mistakeIds, $notes] = $this->contextFor($exam, $kind);
        $spec = $this->buildSpec($exam, $kind, $counts, $difficulty, $data, $preferred, $notes);

        if ($data['action'] === 'prompt') {
            return [
                'prompt' => $this->prompts->paperPromptBundle($exam, $spec),
                'system' => PromptBuilder::SYSTEM,
                'counts' => $counts,
            ];
        }

        $created = $this->gen->import($exam, (string) ($data['text'] ?? ''), ['counts' => $counts]);
        $all = $this->papers->orderQuestions($exam, collect($created), $counts);
        if ($all->isEmpty()) {
            throw new AiException('ai_bad_questions', '解析出的题目数量为 0，请检查粘贴内容。');
        }

        $title = trim((string) ($data['title'] ?? '')) ?: null;
        $year = isset($data['year']) ? (int) $data['year'] : null;
        $metaYear = $year !== null ? ['year' => $year] : [];

        $paper = $this->papers->createPaper($exam, $kind, $all, $title, $data['duration_min'] ?? $this->papers->defaultDuration($kind), array_merge([
            'source' => 'manual_ai',
            'requested_counts' => $counts,
            'actual_counts' => $this->papers->countByType($all),
            'target_kp_ids' => $preferred,
        ], $metaYear));

        return response()->json(['paper' => Presenter::paperSummary($paper->fresh('attempts'))], 201);
    }

    private function rules(bool $withSource = true): array
    {
        $rules = [
            'kind' => 'required|in:diagnostic,standard,targeted,mock,chapter,mistake,review',
            'title' => 'nullable|string|max:120',
            'counts' => 'nullable|array',
            'counts.single' => 'nullable|integer|min:0|max:60',
            'counts.multiple' => 'nullable|integer|min:0|max:30',
            'counts.judge' => 'nullable|integer|min:0|max:40',
            'counts.short' => 'nullable|integer|min:0|max:10',
            'duration_min' => 'nullable|integer|min:5|max:300',
            'chapter_ids' => 'nullable|array',
            'chapter_ids.*' => 'integer',
            'kp_ids' => 'nullable|array',
            'kp_ids.*' => 'integer',
            'question_ids' => 'nullable|array',
            'question_ids.*' => 'integer',
            'difficulty' => 'nullable|in:easy,balanced,hard',
            'year' => 'nullable|integer|min:1990|max:2100',
            'any_year' => 'nullable|boolean',
        ];
        if ($withSource) {
            $rules['source'] = 'nullable|in:bank,hybrid,fresh';
        }

        return $rules;
    }

    private function resolveCounts(string $kind, ?array $counts): array
    {
        $defaults = $this->papers->defaultCounts($kind);
        $out = [];
        foreach (PaperService::TYPE_ORDER as $type) {
            $v = $counts[$type] ?? null;
            $out[$type] = ($v === null || $v === '') ? (int) $defaults[$type] : max(0, (int) $v);
        }

        return $out;
    }

    /**
     * @return array{0: array<int>, 1: array<int, float>, 2: array<int>, 3: array<int, string>}
     */
    private function contextFor(Exam $exam, string $kind): array
    {
        $preferred = [];
        $weights = [];
        $mistakeIds = [];
        $notes = [];

        if (in_array($kind, ['targeted', 'review'], true)) {
            if ($kind === 'review') {
                $items = $this->targeting->due($exam);
                if (empty($items)) {
                    throw new \DomainException('今天没有到期的复习内容，去学习新知识点吧。');
                }
            } else {
                $items = $this->targeting->priorities($exam, 8);
            }
            $preferred = array_column($items, 'kp_id');
            $weights = $this->targeting->weightMap($items);
            foreach ($items as $it) {
                $notes[$it['kp_id']] = $it['reason'];
            }
            $mistakeIds = Owner::scope(Mistake::where('exam_id', $exam->id)->where('status', 'open'))->pluck('question_id')->map(fn ($v) => (int) $v)->all();
        }

        return [$preferred, $weights, $mistakeIds, $notes];
    }

    private function buildSpec(Exam $exam, string $kind, array $counts, string $difficulty, array $data, array $preferred, array $notes): array
    {
        return [
            'counts' => $counts,
            'difficulty' => $difficulty,
            'mode' => $kind,
            'target_kp_ids' => $preferred,
            'target_notes' => $notes,
            'scope_chapter_ids' => array_map('intval', $data['chapter_ids'] ?? []),
            'scope_kp_ids' => array_map('intval', $data['kp_ids'] ?? []),
            'avoid_stems' => $this->papers->recentStems($exam, 10),
        ];
    }

    private function createPaper(Exam $exam, array $data): Paper
    {
        $kind = $data['kind'];
        $source = $data['source'] ?? 'bank';
        $difficulty = $data['difficulty'] ?? 'balanced';
        $year = isset($data['year']) && $data['year'] !== null && $data['year'] !== '' ? (int) $data['year'] : null;
        // 习题默认推荐最新年份：题库有年份标签且未显式选年份/未要求不限年份时，自动按最新年份优先抽题
        if ($year === null && empty($data['any_year']) && ! in_array($kind, ['mistake', 'review'], true)) {
            $year = $this->papers->defaultQuestionYear($exam);
        }
        $counts = $this->resolveCounts($kind, $data['counts'] ?? null);

        if ($kind === 'mistake') {
            return $this->createMistakePaper($exam, $data);
        }
        if ($kind === 'chapter' && empty($data['chapter_ids']) && empty($data['kp_ids'])) {
            throw new \DomainException('章节练习需要先选择章节或知识点范围。');
        }
        if (array_sum($counts) <= 0) {
            throw new \DomainException('题目数量不能为 0，请至少保留一种题型。');
        }

        [$preferred, $kpWeights, $mistakeIds, $notes] = $this->contextFor($exam, $kind);

        $bank = collect();
        if ($source !== 'fresh') {
            $opts = [
                'chapter_ids' => $data['chapter_ids'] ?? [],
                'kp_ids' => $data['kp_ids'] ?? [],
                'kp_weights' => $kpWeights,
                'focus_preferred' => in_array($kind, ['targeted', 'review'], true),
                'mistake_ids' => $mistakeIds,
                'difficulty' => $difficulty,
                'recent_ids' => $this->papers->recentQuestionIds($exam),
            ];
            if ($year !== null) {
                $opts['year'] = $year;
            }
            if (in_array($kind, ['targeted', 'review'], true) && ! empty($preferred)) {
                $opts['kp_ids'] = $preferred;
            }
            $bank = $this->papers->pickFromBank($exam, $counts, $opts);
        }

        $have = $this->papers->countByType($bank);
        $missing = $source === 'fresh' ? $counts : $this->papers->missingCounts($counts, $have);
        $aiQuestions = collect();

        if (array_sum($missing) > 0 && in_array($source, ['hybrid', 'fresh'], true)) {
            if (! AiClient::isConfigured()) {
                if ($source === 'fresh') {
                    throw new AiException('ai_not_configured', 'AI 命题尚未开启，请联系管理员在后台配置模型服务。');
                }
                // hybrid：后台尚未配置 AI 时静默降级为纯题库组卷，前台用户无需感知 AI 配置
            } else {
                try {
                    $spec = $this->buildSpec($exam, $kind, $missing, $difficulty, $data, $preferred, $notes);
                    $aiQuestions = collect($this->gen->generate($exam, $spec));
                } catch (AiException $e) {
                    // hybrid：AI 调用失败时保留题库部分继续组卷；fresh 直接抛出
                    if ($source === 'fresh') {
                        throw $e;
                    }
                }
            }
        }

        $all = $this->papers->orderQuestions($exam, $bank->merge($aiQuestions), $counts);
        if ($all->isEmpty()) {
            throw new \DomainException('题库中暂无符合条件的题目，请稍后再试或更换练习范围。');
        }

        $aiUsed = $aiQuestions->isNotEmpty();
        $meta = [
            'source' => $aiUsed ? ($source === 'fresh' ? 'ai' : 'hybrid') : 'bank',
            'requested_counts' => $counts,
            'actual_counts' => $this->papers->countByType($all),
            'target_kp_ids' => $preferred,
            'chapter_ids' => array_map('intval', $data['chapter_ids'] ?? []),
            'kp_ids' => array_map('intval', $data['kp_ids'] ?? []),
            'difficulty' => $difficulty,
        ];
        if ($year !== null) {
            $meta['year'] = $year;
        }

        $title = trim((string) ($data['title'] ?? '')) ?: null;

        return $this->papers->createPaper($exam, $kind, $all, $title, $data['duration_min'] ?? $this->papers->defaultDuration($kind), $meta);
    }

    private function createMistakePaper(Exam $exam, array $data): Paper
    {
        $ids = array_values(array_unique(array_map('intval', $data['question_ids'] ?? [])));
        if (empty($ids)) {
            $ids = Owner::scope(Mistake::where('exam_id', $exam->id)->where('status', 'open'))
                ->orderByDesc('last_wrong_at')
                ->limit(30)
                ->pluck('question_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }
        $questions = Question::where('exam_id', $exam->id)->whereIn('id', $ids)->get();
        if ($questions->isEmpty()) {
            throw new \DomainException('当前没有待攻克的错题。');
        }
        $order = array_flip($ids);
        $questions = $questions->sortBy(fn ($q) => $order[$q->id] ?? 999)->values();
        $duration = $data['duration_min'] ?? max(8, (int) ceil(count($questions) * 1.5));
        $title = trim((string) ($data['title'] ?? '')) ?: null;

        return $this->papers->createPaper($exam, 'mistake', $questions, $title, $duration, ['source' => 'bank']);
    }
}
