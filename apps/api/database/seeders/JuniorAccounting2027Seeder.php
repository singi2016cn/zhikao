<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 初级会计 · 2027 年度财政部正式考试大纲升级 Seeder（幂等、非破坏性）：
 * - 可重复执行，不删除任何已有题目或作答记录；
 * - 保留原 6 个教材章与 21 个知识点及其题目关联，按官方 2027 大纲重写讲义，并新增 14 个细分考点；
 * - 导入 2027 新题（按题干去重），2027 题池充足支撑标准卷/模拟考 100% 抽 2027 题；
 * - 原位更新 6 张官方展示卷（2025/2026/2027 × 摸底诊断/标准模拟），标题与 05_accounting.php 保持一致。
 *
 * 单独执行：php artisan db:seed --class=JuniorAccounting2027Seeder --force
 */
class JuniorAccounting2027Seeder extends Seeder
{
    private const CHAPTER_ORDER = [
        '第1章 会计概述与会计基础',
        '第2章 资产',
        '第3章 负债与所有者权益',
        '第4章 收入、费用和利润',
        '第5章 财务报表与成本核算',
        '第6章 经济法基础',
    ];

    public function run(): void
    {
        $exam = Exam::where('name', '初级会计专业技术资格')->first();
        if (! $exam) {
            throw new \RuntimeException('JuniorAccounting2027Seeder: 初级会计考试不存在，请先运行 CatalogExamSeeder');
        }

        $data = require __DIR__.'/data/junior_accounting_2027.php';
        $base = require __DIR__.'/data/exams/05_accounting.php';

        DB::transaction(function () use ($exam, $data, $base) {
            $this->upsertChaptersAndKps($exam, $data);
            $this->upsertExamMetaAndEditions($exam, $data);
            $inserted = $this->seedQuestions($exam, $data['questions']);
            $this->syncShowcasePapers($exam, app(PaperService::class), $base['hot_papers']);

            if ($this->command) {
                $this->command->info("初级会计 2027 大纲升级完成：新增题目 {$inserted} 题，题库共 " . Question::where('exam_id', $exam->id)->count() . ' 题。');
            }
        });

        app(OwnerContext::class)->reset();
    }

    private function upsertChaptersAndKps(Exam $exam, array $data): void
    {
        $existingChapters = $exam->chapters()->get()->keyBy('name');

        foreach (self::CHAPTER_ORDER as $ci => $name) {
            $desc = match ($name) {
                '第1章 会计概述与会计基础' => '对应 2027 实务大纲「一、总论」「二、会计基础」：会计职能与信息质量、会计核算基本要求（2027 新增）、要素与等式、借贷记账法、凭证账簿、账务处理程序与财产清查、会计信息化。',
                '第2章 资产' => '对应 2027 实务大纲「三、资产」（已删除投资性房地产）：货币资金、交易性金融资产、应收及预付款项与减值、存货与期末计量方法、长期股权投资、固定资产、无形资产、长期待摊费用。',
                '第3章 负债与所有者权益' => '对应 2027 实务大纲「四、负债」「五、所有者权益」（已删除应付债券）：短期借款、应付及预收款项、职工薪酬（含离职后福利与辞退福利）、应交税费、长期借款与长期应付款、实收资本与留存收益。',
                '第4章 收入、费用和利润' => '对应 2027 实务大纲「六、收入」「七、费用」「八、利润」：五步法确认计量、履约义务与交易价格分摊、合同成本、营业成本、税金及附加与期间费用、营业外收支、所得税费用与本年利润。',
                '第5章 财务报表与成本核算' => '对应 2027 实务大纲「九、财务报告」（暂未引入新列报准则）「十、产品成本核算」「十一、政府会计基础」。',
                '第6章 经济法基础' => '对应 2027 经济法大纲「一」～「八」：总论（删法的本质与特征）、会计法律制度、支付结算、货物劳务税（增值税法口径）、所得税（删所得来源确定）、财产和行为税、税收征管（新增数字化）、劳动合同与社保。',
                default => '',
            };

            $chapter = $existingChapters->get($name);
            if ($chapter) {
                $chapter->update(['description' => $desc, 'position' => $ci]);
            } else {
                $chapter = Chapter::create(['exam_id' => $exam->id, 'name' => $name, 'description' => $desc, 'position' => $ci]);
            }

            $kpPos = $chapter->kps()->max('position') ?? -1;
            foreach ($data['new_kps'][$name] ?? [] as $kpRow) {
                [$kpName, $summary, $importance] = $kpRow;
                $kp = $chapter->kps()->where('name', $kpName)->first();
                if ($kp) {
                    $kp->update(['summary' => $summary, 'importance' => $importance]);
                } else {
                    $chapter->kps()->create([
                        'exam_id' => $exam->id,
                        'name' => $kpName,
                        'summary' => $summary,
                        'importance' => $importance,
                        'position' => ++$kpPos,
                    ]);
                }
            }
        }
    }

    private function upsertExamMetaAndEditions(Exam $exam, array $data): void
    {
        $spec = $data['edition_2027'];
        $exam->load('chapters.kps');

        $kpNotes2027 = $spec['kp_notes_extra'];
        foreach ($exam->chapters as $chapter) {
            foreach ($chapter->kps as $kp) {
                if (! isset($kpNotes2027[$kp->name])) {
                    $kpNotes2027[$kp->name] = "【2027 版教材讲义】{$kp->summary}";
                }
            }
        }

        $edition2027 = [
            'year' => 2027,
            'label' => $spec['label'],
            'note' => $spec['note'],
            'changes' => $spec['changes'],
            'chapter_notes' => $spec['chapter_notes'],
            'kp_notes' => $kpNotes2027,
        ];

        $editions = collect($exam->syllabus_editions ?? [])->keyBy('year');
        // 2026 与 2025 版次保留并补充 2027 新增知识点的往年对照说明
        foreach ([2026, 2025] as $pastYear) {
            $past = $editions->get($pastYear);
            if (is_array($past)) {
                $past['kp_notes'] = array_merge($past['kp_notes'] ?? [], $spec['past_kp_notes']);
                $editions->put($pastYear, $past);
            }
        }
        $editions->put(2027, $edition2027);
        $sortedEditions = $editions->values()->sortByDesc('year')->values()->all();

        $exam->update([
            'description' => '初级会计专业技术资格考试（已按财政部 2026 年 12 月发布的 2027 年正式大纲更新）：《初级会计实务》与《经济法基础》双科配套教材讲义、2027 年最新题库与标准模拟卷。新增「会计核算的基本要求」「税收征管数字化」考点，删除投资性房地产、应付债券及指定旧考点，存货期末计量与职工薪酬按新口径编写；支持 2027/2026/2025 年份大纲与题目切换。',
            'syllabus_editions' => $sortedEditions,
        ]);
    }

    private function seedQuestions(Exam $exam, array $rows): int
    {
        $chapters = $exam->chapters()->with('kps')->get()->keyBy('name');
        $existingStems = Question::where('exam_id', $exam->id)->pluck('stem')->flip()->all();
        $inserted = 0;

        foreach ($rows as $i => $row) {
            [$chapterName, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
            if (isset($existingStems[$stem])) {
                continue;
            }

            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 章节不存在 [{$chapterName}]（第 " . ($i + 1) . ' 题）');
            }

            $kpIds = [];
            foreach ($kpNames as $kpName) {
                $kp = $chapter->kps->firstWhere('name', $kpName);
                if (! $kp) {
                    throw new \RuntimeException("JuniorAccounting2027Seeder: 知识点不存在 [{$chapterName} / {$kpName}]（第 " . ($i + 1) . ' 题）');
                }
                $kpIds[] = $kp->id;
            }

            if ($type === 'judge') {
                $opts = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
            } else {
                if (! is_array($options) || count($options) < 3) {
                    throw new \RuntimeException("JuniorAccounting2027Seeder: 选项不足（第 " . ($i + 1) . " 题 {$stem}）");
                }
                $opts = [];
                foreach (array_values($options) as $j => $text) {
                    $opts[] = ['key' => chr(65 + $j), 'text' => $text];
                }
            }

            $keys = array_column($opts, 'key');
            $answer = array_values($answer);
            sort($answer);
            if ($answer === [] || array_diff($answer, $keys)) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 答案不在选项内（第 " . ($i + 1) . " 题 {$stem}）");
            }
            if ($type === 'single' && count($answer) !== 1) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 单选题答案不唯一（第 " . ($i + 1) . " 题 {$stem}）");
            }
            if ($type === 'multiple' && count($answer) < 2) {
                throw new \RuntimeException("JuniorAccounting2027Seeder: 多选题答案少于 2 个（第 " . ($i + 1) . " 题 {$stem}）");
            }

            $q = Question::create([
                'exam_id' => $exam->id,
                'chapter_id' => $chapter->id,
                'type' => $type,
                'difficulty' => $difficulty,
                'stem' => $stem,
                'options' => $opts,
                'answer' => $answer,
                'explanation' => $explanation,
                'source' => 'builtin',
                'year' => 2027,
            ]);
            $q->knowledgePoints()->sync($kpIds);
            $existingStems[$stem] = true;
            $inserted++;
        }

        return $inserted;
    }

    private function syncShowcasePapers(Exam $exam, PaperService $papers, array $hotSpecs): void
    {
        app(OwnerContext::class)->reset();
        $papersService = app(PaperService::class);
        $keptIds = [];

        foreach ($hotSpecs as $spec) {
            $kind = $spec['kind'];
            $year = (int) $spec['year'];
            $counts = $papersService->defaultCounts($kind);
            $picked = $papersService->pickFromBank($exam, $counts, ['difficulty' => 'balanced', 'year' => $year]);
            if ($picked->isEmpty()) {
                continue;
            }
            $ordered = $papersService->orderQuestions($exam, $picked, $counts);
            $meta = [
                'source' => 'bank',
                'requested_counts' => $counts,
                'showcase' => true,
                'year' => $year,
            ];
            if ($year === 2027) {
                $meta['syllabus'] = '2027-official';
            }

            $total = 0.0;
            foreach ($ordered as $q) {
                $total += (float) (PaperService::SCORE_RULE[$q->type] ?? 2);
            }
            $total = round($total, 1);

            // 优先原位更新同 kind + year 的公开展示卷，保持试卷 ID 与历史链接稳定
            $paper = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->where('kind', $kind)
                ->where('year', $year)
                ->get()
                ->first(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));

            if ($paper) {
                $paper->update([
                    'title' => $spec['title'],
                    'question_ids' => $ordered->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'duration_min' => $spec['minutes'] ?? $papersService->defaultDuration($kind),
                    'total_score' => $total,
                    'pass_score' => round($total * (float) $exam->pass_ratio, 1),
                    'score_rule' => PaperService::SCORE_RULE,
                    'status' => 'ready',
                    'meta' => $meta,
                    'user_id' => null,
                    'guest_id' => null,
                ]);
            } else {
                $paper = $papersService->createPaper($exam, $kind, $ordered, $spec['title'], $spec['minutes'] ?? null, $meta);
            }

            $keptIds[] = $paper->id;
        }

        // 清理多余的旧公开展示卷（仅删除无作答记录的展示卷，保护真实作答历史）
        Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false) && ! in_array($p->id, $keptIds, true))
            ->each(function (Paper $p) {
                if ($p->attempts()->count() === 0) {
                    $p->delete();
                }
            });
    }
}
