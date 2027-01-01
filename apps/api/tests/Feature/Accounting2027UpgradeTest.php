<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 中级会计 / 高级会计 / 注册会计师 2027 年度大纲升级测试（事务回滚，不改演示数据）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao php artisan test --filter=Accounting2027UpgradeTest
 */
class Accounting2027UpgradeTest extends TestCase
{
    use DatabaseTransactions;

    private const EXAMS = [
        '中级会计专业技术资格' => ['kp_min' => 28, 'change_keyword' => '预算体系'],
        '高级会计专业技术资格' => ['kp_min' => 31, 'change_keyword' => '成本管理概念的转变'],
        '注册会计师' => ['kp_min' => 32, 'change_keyword' => '可持续信息披露'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions') || ! Schema::hasColumn('exams', 'syllabus_editions')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    public function test_three_exams_have_2027_editions_and_syllabus_aligned_knowledge_points(): void
    {
        $y = (int) date('Y');
        $this->assertSame(2027, $y, '测试环境年份应为 2027');

        foreach (self::EXAMS as $name => $expect) {
            $exam = Exam::where('name', $name)->first();
            $this->assertNotNull($exam, "{$name} 未上线");

            $detail = $this->getJson("/api/exams/{$exam->id}")->assertOk()->json('exam');
            $this->assertSame([$y, $y - 1], $detail['syllabus_years'], "{$name} 应有两个年度大纲版本（2027 / 2026）");
            $this->assertSame($y, $detail['default_year'], "{$name} 默认推荐最新年份");
            $this->assertSame($y, $detail['selected_year']);
            $this->assertTrue($detail['syllabus_edition']['is_latest']);
            $this->assertStringContainsString((string) $y, $detail['syllabus_edition']['label']);
            $this->assertNotEmpty($detail['syllabus_edition']['changes']);
            $this->assertStringContainsString($expect['change_keyword'], implode(' ', $detail['syllabus_edition']['changes']), "{$name} 变化要点应包含最新大纲调整");

            $chapters = $detail['chapters'];
            $expectedChapters = ['中级会计专业技术资格' => 19, '高级会计专业技术资格' => 11, '注册会计师' => 28][$name];
            $this->assertCount($expectedChapters, $chapters, "{$name} 应按实际大纲拆分为 {$expectedChapters} 章");

            $kps = collect($chapters)->flatMap(fn ($c) => $c['kps']);
            $this->assertGreaterThanOrEqual($expect['kp_min'], $kps->count(), "{$name} 升级后知识点数量不足");
            $this->assertTrue(
                $kps->every(fn ($kp) => $kp['has_year_summary'] && str_contains((string) $kp['summary'], "{$y} 版教材")),
                "{$name} 全部知识点都应有 2027 版教材讲义"
            );
            $this->assertTrue(
                collect($chapters)->every(fn ($c) => ! empty($c['year_note'])),
                "{$name} 每章都应有 2027 年度章节说明"
            );

            // 每个知识点至少关联一道题（避免新增 KP 成为空壳）
            foreach (KnowledgePoint::where('exam_id', $exam->id)->get() as $kp) {
                $hasQuestion = Question::where('exam_id', $exam->id)
                    ->whereHas('knowledgePoints', fn ($q) => $q->where('knowledge_points.id', $kp->id))
                    ->exists();
                $this->assertTrue($hasQuestion, "{$name} 知识点「{$kp->name}」缺少配套题目");
            }

            // 切换往年不丢失知识点，且 2026/2025 版本补充了新增知识点的对照说明
            $past = $this->getJson("/api/exams/{$exam->id}?year=".($y - 1))->assertOk()->json('exam');
            $ids = fn (array $d) => collect($d['chapters'])->flatMap(fn ($c) => collect($c['kps'])->pluck('id'))->sort()->values()->all();
            $this->assertSame($ids($detail), $ids($past), "{$name} 跨年份应共享知识点 ID");
            $pastKps = collect($past['chapters'])->flatMap(fn ($c) => $c['kps']);
            $this->assertTrue(
                $pastKps->contains(fn ($kp) => $kp['has_year_summary'] && str_contains((string) $kp['summary'], ($y - 1).' 版教材')),
                "{$name} 2026 版应显示往年教材讲义"
            );
        }
    }

    public function test_senior_accounting_follows_official_2027_outline_changes(): void
    {
        $exam = Exam::where('name', '高级会计专业技术资格')->firstOrFail();
        $detail = $this->getJson("/api/exams/{$exam->id}")->assertOk()->json('exam');

        $chapterNames = collect($detail['chapters'])->pluck('name')->all();
        $this->assertContains('第2章 企业全面预算管理', $chapterNames);
        $this->assertContains('第4章 企业投资融资、集团资金管理与并购重组', $chapterNames);
        $this->assertContains('第9章 金融工具', $chapterNames);
        $this->assertContains('第11章 行政事业单位财务与会计财务相关问题', $chapterNames);

        $kps = collect($detail['chapters'])->flatMap(fn ($c) => $c['kps'])->keyBy('name');
        foreach ([
            '战略成本管理与成本管理概念转变',
            '作业成本法、目标成本法与变动成本法',
            '绩效棱柱模型与关键绩效指标法',
            '企业集团资金管理与司库管理',
            '行政事业单位预算与财务管理',
            '业财融合与财务共享服务',
            '数智化转型与数据资源会计处理',
            '财会监督与可持续信息披露',
        ] as $kpName) {
            $this->assertTrue($kps->has($kpName), "高级会计缺少 2027 大纲知识点「{$kpName}」");
        }

        $note = $detail['syllabus_edition']['note'];
        $this->assertStringContainsString('2027 年度高级会计专业技术资格考试大纲', $note);
        $this->assertStringContainsString('财会〔2026〕11', implode(' ', $detail['syllabus_edition']['changes']), '应说明新列报准则暂不引入');
    }

    public function test_question_banks_cover_two_years_and_showcase_papers_are_pure_year(): void
    {
        $y = (int) date('Y');

        foreach (array_keys(self::EXAMS) as $name) {
            $exam = Exam::where('name', $name)->firstOrFail();

            foreach ([$y, $y - 1] as $year) {
                $pool = Question::where('exam_id', $exam->id)->where('year', $year)->get();
                $byType = $pool->countBy('type');
                $this->assertGreaterThanOrEqual(22, $byType['single'] ?? 0, "{$name} {$year} 年单选题不足 22 题，无法组成纯年份标准卷");
                $this->assertGreaterThanOrEqual(4, $byType['multiple'] ?? 0, "{$name} {$year} 年多选题不足 4 题");
                $this->assertGreaterThanOrEqual(4, $byType['judge'] ?? 0, "{$name} {$year} 年判断题不足 4 题");
                $this->assertGreaterThanOrEqual(30, $pool->count(), "{$name} {$year} 年题池不足 30 题");
            }
            $this->assertSame(0, Question::where('exam_id', $exam->id)->where('year', 2025)->count(), "{$name} 不应保留 2025 历史题目");
            $this->assertGreaterThanOrEqual(46, Question::where('exam_id', $exam->id)->where('year', $y)->count(), "{$name} 2027 题池应不少于 46 题");

            $showcases = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->get()
                ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false))
                ->values();
            $this->assertCount(4, $showcases, "{$name} 应有 4 张官方展示卷（2027 / 2026 × 诊断 / 标准）");
            $this->assertSame([$y - 1, $y], $showcases->pluck('year')->map(fn ($v) => (int) $v)->unique()->sort()->values()->all());

            foreach ($showcases as $paper) {
                $years = Question::whereIn('id', $paper->question_ids ?? [])->pluck('year')->map(fn ($v) => (int) $v)->unique()->all();
                $this->assertSame([(int) $paper->year], $years, "{$name} 展示卷「{$paper->title}」应 100% 取自当年题库");
            }
        }
    }

    public function test_dynamic_papers_for_all_three_exams_use_only_the_selected_year(): void
    {
        $y = (int) date('Y');

        foreach (array_keys(self::EXAMS) as $name) {
            $exam = Exam::where('name', $name)->firstOrFail();

            foreach ([$y, $y - 1] as $year) {
                $created = $this->postJson("/api/exams/{$exam->id}/papers", [
                    'kind' => 'standard',
                    'source' => 'bank',
                    'year' => $year,
                ])->assertCreated()->json('paper');
                $this->assertSame($year, (int) $created['year']);

                $paper = Paper::findOrFail($created['id']);
                $qYears = Question::whereIn('id', $paper->question_ids)->pluck('year');
                $this->assertCount(30, $qYears);
                $this->assertTrue($qYears->every(fn ($yr) => (int) $yr === $year), "{$name} {$year} 年动态组卷应全部来自当年题库");
            }
        }
    }
}
