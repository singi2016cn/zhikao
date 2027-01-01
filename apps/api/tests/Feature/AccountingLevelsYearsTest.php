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
 * 会计等级细分（初级 / 中级 / 高级 / 注册会计师）与年份版本（默认最新年份，往年可搜索查看）测试。
 * 需连接已迁移并 seed 过的 PostgreSQL 库，事务回滚不影响演示数据：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao php artisan test --filter=AccountingLevelsYearsTest
 */
class AccountingLevelsYearsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions') || ! Schema::hasColumn('questions', 'year')) {
            $this->markTestSkipped('请使用已迁移（含 year 列）的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    public function test_accounting_directory_item_exposes_three_levels_and_cpa_stays_independent(): void
    {
        $res = $this->getJson('/api/directory')->assertOk();
        $tracks = $res->json('directory.tracks');
        $items = collect($tracks)->flatMap(fn ($t) => collect($t['types'])->flatMap(fn ($ty) => $ty['items']))->values();

        $accounting = $items->firstWhere('name', '会计专业技术资格');
        $this->assertNotNull($accounting);
        $this->assertCount(3, $accounting['exams'], '会计专业技术资格目录项应关联初级、中级、高级三场考试');
        $this->assertSame(
            ['初级会计', '中级会计', '高级会计'],
            collect($accounting['exams'])->pluck('short_name')->all()
        );
        $this->assertSame('初级会计专业技术资格', $accounting['exams'][0]['name'], '目录卡默认关联考试为初级会计');

        $cpa = Exam::where('name', '注册会计师')->first();
        $this->assertNotNull($cpa);
        $this->assertSame($items->firstWhere('name', '注册会计师')['id'], $cpa->directory_item_id, '注册会计师属于独立目录项');
    }

    public function test_junior_accounting_uses_actual_nineteen_chapters_from_official_syllabus(): void
    {
        $exam = Exam::where('name', '初级会计专业技术资格')->first();
        $this->assertNotNull($exam);

        $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();
        $this->assertCount(19, $chapters, '初级会计应按实际教材拆分为 19 章');

        $practice = $chapters->filter(fn ($c) => str_starts_with($c->name, '初级会计实务 · '))->values();
        $law = $chapters->filter(fn ($c) => str_starts_with($c->name, '经济法基础 · '))->values();
        $this->assertCount(11, $practice, '《初级会计实务》应为 11 章');
        $this->assertCount(8, $law, '《经济法基础》应为 8 章');

        $this->assertSame([
            '初级会计实务 · 第1章 总论',
            '初级会计实务 · 第2章 会计基础',
            '初级会计实务 · 第3章 资产',
            '初级会计实务 · 第4章 负债',
            '初级会计实务 · 第5章 所有者权益',
            '初级会计实务 · 第6章 收入',
            '初级会计实务 · 第7章 费用',
            '初级会计实务 · 第8章 利润',
            '初级会计实务 · 第9章 财务报告',
            '初级会计实务 · 第10章 产品成本核算',
            '初级会计实务 · 第11章 政府会计基础',
        ], $practice->pluck('name')->all());

        $this->assertSame([
            '经济法基础 · 第1章 总论',
            '经济法基础 · 第2章 会计法律制度',
            '经济法基础 · 第3章 支付结算法律制度',
            '经济法基础 · 第4章 税法概述及货物和劳务税法律制度',
            '经济法基础 · 第5章 所得税法律制度',
            '经济法基础 · 第6章 财产和行为税法律制度',
            '经济法基础 · 第7章 税收征管法律制度',
            '经济法基础 · 第8章 劳动合同与社会保险法律制度',
        ], $law->pluck('name')->all());

        // 每章都有知识点与题目，每个知识点都有配套题目
        $questions = Question::where('exam_id', $exam->id)->with('knowledgePoints')->get();
        $this->assertSame(161, $questions->count());
        $perKp = [];
        foreach ($questions as $q) {
            $this->assertNotEmpty($q->knowledgePoints, "题目 {$q->id} 未关联知识点");
            foreach ($q->knowledgePoints as $kp) {
                $perKp[$kp->id] = ($perKp[$kp->id] ?? 0) + 1;
            }
        }
        $this->assertSame(61, KnowledgePoint::where('exam_id', $exam->id)->count());
        foreach ($chapters as $chapter) {
            $this->assertNotEmpty($chapter->kps, "章节「{$chapter->name}」缺少知识点");
            foreach ($chapter->kps as $kp) {
                $this->assertGreaterThan(0, $perKp[$kp->id] ?? 0, "知识点「{$kp->name}」没有题目");
            }
            $this->assertGreaterThan(0, Question::where('exam_id', $exam->id)->where('chapter_id', $chapter->id)->count(), "章节「{$chapter->name}」没有题目");
        }

        // 两个年份版本（2027 / 2026，不再保留 2025 历史）的章节说明与知识点讲义均覆盖新 19 章 / 61 个知识点
        $editions = collect($exam->syllabus_editions);
        $this->assertSame([2027, 2026], $editions->pluck('year')->all());
        foreach ($editions as $edition) {
            $this->assertCount(19, $edition['chapter_notes'] ?? [], "{$edition['year']} 版章节说明应覆盖 19 章");
            $this->assertCount(61, $edition['kp_notes'] ?? [], "{$edition['year']} 版讲义应覆盖 61 个知识点");
        }
    }

    public function test_accounting_official_papers_cover_two_years_and_can_be_filtered_by_year(): void
    {
        $y = (int) date('Y');
        foreach (['初级会计专业技术资格', '中级会计专业技术资格', '高级会计专业技术资格', '注册会计师'] as $name) {
            $exam = Exam::where('name', $name)->first();
            $this->assertNotNull($exam, "{$name} 未上线");

            $papers = collect($this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
            $official = $papers->filter(fn ($p) => ($p['meta']['showcase'] ?? false) === true)->values();
            $this->assertCount(4, $official, "{$name} 应有 2 个年份 × 2 张官方展示卷");
            $this->assertSame([$y - 1, $y], $official->pluck('year')->unique()->sort()->values()->all());

            foreach ($official as $p) {
                $this->assertSame($p['question_count'] === 20 || $p['question_count'] === 30, true);
                $expectedCount = $p['kind'] === 'diagnostic' ? 20 : 30;
                $this->assertSame($expectedCount, $p['question_count'], "试卷 {$p['title']} 题量不符");
            }

            $filtered = collect($this->getJson("/api/exams/{$exam->id}/papers?year=".($y - 1))->assertOk()->json('papers'));
            $this->assertNotEmpty($filtered);
            $this->assertTrue($filtered->every(fn ($p) => $p['year'] === $y - 1), '?year= 过滤结果应全部为指定年份试卷');
        }
    }

    public function test_dynamic_paper_defaults_to_latest_year_and_supports_past_year_or_any_year(): void
    {
        $y = (int) date('Y');
        $exam = Exam::where('name', '初级会计专业技术资格')->first();
        $this->assertNotNull($exam);

        // 1) 未指定年份 → 默认最新年份，且 2027 池足够 22/4/4，标准卷应 100% 为最新年份题目
        $created = $this->postJson("/api/exams/{$exam->id}/papers", ['kind' => 'standard', 'source' => 'bank'])->assertCreated()->json('paper');
        $this->assertSame($y, $created['year']);
        $this->assertSame($y, (int) ($created['meta']['year'] ?? 0));
        $paper = Paper::findOrFail($created['id']);
        $qYears = Question::whereIn('id', $paper->question_ids)->pluck('year');
        $this->assertCount(30, $qYears);
        $this->assertTrue($qYears->every(fn ($yr) => (int) $yr === $y), '默认组卷应全部来自最新年份题库');

        // 2) 指定往年 → 优先抽该年份题目（当年池全部入选）
        $past = $y - 1;
        $pastPoolCount = Question::where('exam_id', $exam->id)->where('year', $past)->count();
        $createdPast = $this->postJson("/api/exams/{$exam->id}/papers", ['kind' => 'standard', 'source' => 'bank', 'year' => $past])->assertCreated()->json('paper');
        $this->assertSame($past, $createdPast['year']);
        $pastPaper = Paper::findOrFail($createdPast['id']);
        $samePastCount = Question::whereIn('id', $pastPaper->question_ids)->where('year', $past)->count();
        $this->assertSame(min(30, $pastPoolCount), $samePastCount, '往年组卷应优先抽满该年份题池');
        $this->assertGreaterThan(0, $samePastCount);

        // 3) any_year=true → 不限年份组卷，试卷 year 为 null
        $any = $this->postJson("/api/exams/{$exam->id}/papers", ['kind' => 'standard', 'source' => 'bank', 'any_year' => true])->assertCreated()->json('paper');
        $this->assertNull($any['year']);
    }

    public function test_syllabus_and_textbook_default_to_latest_year_and_allow_switching_and_search(): void
    {
        $y = (int) date('Y');
        $exam = Exam::where('name', '初级会计专业技术资格')->first();
        $this->assertNotNull($exam);

        $latest = $this->getJson("/api/exams/{$exam->id}")->assertOk()->json('exam');
        $this->assertSame([$y, $y - 1], $latest['syllabus_years']);
        $this->assertSame($y, $latest['default_year']);
        $this->assertSame($y, $latest['selected_year']);
        $this->assertTrue($latest['syllabus_edition']['is_latest']);

        $findSummary = function (array $detail, string $kpName): ?string {
            foreach ($detail['chapters'] as $ch) {
                foreach ($ch['kps'] as $kp) {
                    if ($kp['name'] === $kpName) {
                        return $kp['summary'];
                    }
                }
            }

            return null;
        };

        $summaryLatest = $findSummary($latest, '增值税与消费税');
        $this->assertNotEmpty($summaryLatest);
        $this->assertStringContainsString("{$y} 版教材", (string) $summaryLatest);

        // 切换往年
        $past = $this->getJson("/api/exams/{$exam->id}?year=".($y - 1))->assertOk()->json('exam');
        $this->assertSame($y - 1, $past['selected_year']);
        $this->assertFalse($past['syllabus_edition']['is_latest']);
        $summaryPast = $findSummary($past, '增值税与消费税');
        $this->assertStringContainsString(($y - 1).' 版教材', (string) $summaryPast);
        $this->assertNotSame($summaryLatest, $summaryPast);

        // 切换往年不丢失知识点 ID 与掌握度状态（知识点 id 集合一致）
        $ids = fn (array $d) => collect($d['chapters'])->flatMap(fn ($c) => collect($c['kps'])->pluck('id'))->sort()->values()->all();
        $this->assertSame($ids($latest), $ids($past));

        // 非会计考试同样提供 2027 / 2026 双年份版本（不再保留 2025 历史）
        $other = Exam::where('name', '教师资格考试')->first();
        if ($other) {
            $otherDetail = $this->getJson("/api/exams/{$other->id}")->assertOk()->json('exam');
            $this->assertSame([$y, $y - 1], $otherDetail['syllabus_years']);
            $this->assertSame($y, $otherDetail['default_year']);
            $otherPast = $this->getJson("/api/exams/{$other->id}?year=".($y - 1))->assertOk()->json('exam');
            $this->assertSame($y - 1, $otherPast['selected_year']);
            $this->assertFalse($otherPast['syllabus_edition']['is_latest']);
        }
    }

    public function test_home_exams_keep_popularity_order_with_three_accounting_levels_adjacent(): void
    {
        $exams = collect($this->getJson('/api/home')->assertOk()->json('exams'))->values();
        $names = $exams->pluck('name');
        $this->assertTrue($names->contains('初级会计专业技术资格'));
        $this->assertTrue($names->contains('中级会计专业技术资格'));
        $this->assertTrue($names->contains('高级会计专业技术资格'));
        $this->assertTrue($names->contains('注册会计师'));

        $idx = $names->search('初级会计专业技术资格');
        $this->assertSame('中级会计专业技术资格', $exams[$idx + 1]['name'] ?? null, '初级会计后应紧接中级会计（同为热度 #8）');
        $this->assertSame('高级会计专业技术资格', $exams[$idx + 2]['name'] ?? null, '中级会计后应紧接高级会计');

        // 首页热门试卷仍为热度前 6 场考试各一张
        $hot = collect($this->getJson('/api/home')->assertOk()->json('hot_papers'));
        $this->assertCount(6, $hot);
        $this->assertCount(6, $hot->pluck('exam.id')->unique());
    }
}
