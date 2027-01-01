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
 * 全部职业资格考试 2027 / 2026 双年份版本与第一批实际大纲章节测试（事务回滚）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=CatalogSyllabusYearsTest
 */
class CatalogSyllabusYearsTest extends TestCase
{
    use DatabaseTransactions;

    private const BATCH1_CHAPTER_COUNTS = [
        '教师资格考试' => 11,
        '法律职业资格考试' => 15,
        '建造师' => 12,
        '护士执业资格考试' => 9,
        '执业医师资格考试' => 10,
        '执业药师' => 8,
        '经济专业技术资格' => 10,
        '社会工作者职业资格' => 10,
    ];

    private const BATCH2_CHAPTER_COUNTS = [
        '监理工程师' => 9,
        '造价工程师' => 8,
        '注册安全工程师' => 10,
        '注册消防工程师' => 10,
        '注册建筑师' => 8,
        '房地产估价师' => 8,
        '注册城乡规划师' => 8,
        '专利代理师' => 8,
        '导游资格' => 8,
        '演出经纪人员资格' => 8,
    ];

    private const BATCH3_CHAPTER_COUNTS = [
        '船员资格' => 7,
        '执业兽医资格考试' => 9,
        '注册验船师' => 7,
        '新闻记者职业资格' => 9,
        '广播电视播音员主持人资格' => 8,
        '注册测绘师' => 8,
        '注册核安全工程师' => 9,
        '注册计量师' => 8,
        '特种设备检验检测人员资格' => 9,
        '勘察设计注册工程师' => 8,
    ];

    private const BATCH4_CHAPTER_COUNTS = [
        '拍卖师' => 8,
        '航空人员资格' => 9,
        '母婴保健技术服务人员资格' => 9,
        '核安全设备无损检验人员资格' => 9,
        '核设施操纵人员资格' => 8,
        '中国委托公证人资格（香港、澳门）' => 7,
        '税务师' => 7,
        '资产评估师' => 8,
        '审计专业技术资格' => 8,
    ];

    private const BATCH5_CHAPTER_COUNTS = [
        '房地产经纪专业人员职业资格' => 8,
        '证券期货基金业从业人员资格' => 9,
        '银行业专业人员职业资格' => 8,
        '环境影响评价工程师' => 9,
        '卫生专业技术资格' => 9,
        '通信专业技术人员职业资格' => 9,
        '翻译专业资格' => 8,
        '统计专业技术资格' => 9,
        '出版专业技术人员职业资格' => 8,
        '工程咨询（投资）专业技术人员职业资格' => 9,
    ];

    private const BATCH6_CHAPTER_COUNTS = [
        '矿业权评估师' => 9,
        '不动产登记代理专业人员职业资格' => 8,
        '水利工程质量检测员资格' => 8,
        '公路水运工程试验检测专业技术人员职业资格' => 9,
        '设备监理师' => 8,
        '认证人员职业资格' => 8,
        '精算师' => 8,
        '机动车检测维修专业技术人员职业资格' => 8,
        '文物保护工程从业资格' => 8,
        '养老服务师' => 8,
    ];

    private const BATCH7_CHAPTER_COUNTS = [
        '消防设施操作员' => 9,
        '特种作业人员' => 9,
        '安全保护服务人员' => 7,
        '特种设备安全管理和作业人员' => 9,
        '建筑施工特种作业人员' => 8,
        '健身和娱乐场所服务人员' => 9,
        '消防和应急救援人员' => 9,
        '航空运输服务人员' => 9,
        '道路运输从业人员' => 8,
        '危险货物、化学品运输从业人员' => 9,
    ];

    private const BATCH8_CHAPTER_COUNTS = [
        '轨道交通运输服务人员' => 12,
        '焊工' => 11,
        '家畜繁殖员' => 11,
        '注册会计师' => 28,
        '中级会计专业技术资格' => 19,
        '高级会计专业技术资格' => 11,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions') || ! Schema::hasColumn('exams', 'syllabus_editions')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    public function test_every_exam_has_2027_and_2026_editions_without_2025_history(): void
    {
        $exams = Exam::all();
        $this->assertGreaterThanOrEqual(75, $exams->count());

        foreach ($exams as $exam) {
            $years = collect($exam->syllabus_editions ?? [])->pluck('year')->map(fn ($y) => (int) $y)->all();
            $this->assertSame([2027, 2026], $years, "{$exam->name} 应只有 2027 / 2026 两个年份版本");

            $edition2027 = collect($exam->syllabus_editions)->firstWhere('year', 2027);
            $this->assertNotEmpty($edition2027['note'] ?? null, "{$exam->name} 2027 版缺少说明");
            $this->assertNotEmpty($edition2027['chapter_notes'] ?? [], "{$exam->name} 2027 版缺少章节说明");
            $this->assertNotEmpty($edition2027['kp_notes'] ?? [], "{$exam->name} 2027 版缺少知识点讲义");

            $edition2026 = collect($exam->syllabus_editions)->firstWhere('year', 2026);
            $this->assertNotEmpty($edition2026['chapter_notes'] ?? [], "{$exam->name} 2026 版缺少章节说明");
            $this->assertNotEmpty($edition2026['kp_notes'] ?? [], "{$exam->name} 2026 版缺少知识点讲义");

            // 每个考试都有 2027 / 2026 年份题目池，且满足标准卷题型下限；无 2025 题目
            foreach ([2027, 2026] as $year) {
                $pool = Question::where('exam_id', $exam->id)->where('year', $year)->get();
                $byType = $pool->countBy('type');
                $this->assertGreaterThanOrEqual(22, $byType['single'] ?? 0, "{$exam->name} {$year} 单选题不足 22");
                $this->assertGreaterThanOrEqual(4, $byType['multiple'] ?? 0, "{$exam->name} {$year} 多选题不足 4");
                $this->assertGreaterThanOrEqual(4, $byType['judge'] ?? 0, "{$exam->name} {$year} 判断题不足 4");
            }
            $this->assertSame(0, Question::where('exam_id', $exam->id)->where('year', 2025)->count(), "{$exam->name} 不应保留 2025 题目");
            $this->assertSame(0, Question::where('exam_id', $exam->id)->whereNull('year')->count(), "{$exam->name} 不应存在未标年份题目");

            // 每场考试 4 张公开年份展示卷（2027/2026 × 诊断/标准），且 100% 取自当年题库
            $showcases = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->get()
                ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false))
                ->values();
            $this->assertCount(4, $showcases, "{$exam->name} 应有 4 张公开年份展示卷");
            foreach ($showcases as $paper) {
                $qYears = Question::whereIn('id', $paper->question_ids ?? [])->pluck('year')->map(fn ($v) => (int) $v)->unique()->values()->all();
                $this->assertSame([(int) $paper->year], $qYears, "{$exam->name} 展示卷「{$paper->title}」应 100% 取自当年题库");
            }
        }
    }

    public function test_batch1_exams_follow_actual_syllabus_chapter_structure(): void
    {
        foreach (self::BATCH1_CHAPTER_COUNTS + self::BATCH2_CHAPTER_COUNTS + self::BATCH3_CHAPTER_COUNTS + self::BATCH4_CHAPTER_COUNTS + self::BATCH5_CHAPTER_COUNTS + self::BATCH6_CHAPTER_COUNTS + self::BATCH7_CHAPTER_COUNTS + self::BATCH8_CHAPTER_COUNTS as $name => $expectedCount) {
            $exam = Exam::where('name', $name)->first();
            $this->assertNotNull($exam, "{$name} 未上线");

            $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();
            $this->assertCount($expectedCount, $chapters, "{$name} 应按实际大纲拆分为 {$expectedCount} 章");

            foreach ($chapters as $chapter) {
                $this->assertNotEmpty($chapter->kps, "{$name} 章节「{$chapter->name}」缺少知识点");
                $this->assertGreaterThan(
                    0,
                    Question::where('exam_id', $exam->id)->where('chapter_id', $chapter->id)->count(),
                    "{$name} 章节「{$chapter->name}」缺少题目"
                );
            }
        }

        // 抽查具体章节名符合 2026 最新大纲口径
        $teacher = Exam::where('name', '教师资格考试')->firstOrFail();
        $teacherChapters = $teacher->chapters()->orderBy('position')->pluck('name')->all();
        $this->assertContains('职业理念', $teacherChapters);
        $this->assertContains('中学生学习心理', $teacherChapters);

        $nurse = Exam::where('name', '护士执业资格考试')->firstOrFail();
        $this->assertContains('妇产科护理', $nurse->chapters()->pluck('name')->all());

        $builder = Exam::where('name', '建造师')->firstOrFail();
        $this->assertContains('市政公用工程施工技术', $builder->chapters()->pluck('name')->all());
    }

    public function test_legal_exam_has_no_duplicate_questions_and_complete_knowledge_points(): void
    {
        $exam = Exam::where('name', '法律职业资格考试')->firstOrFail();
        $this->assertSame(15, $exam->chapters()->count(), '法考应按客观题 15 个科目设置章节');
        $this->assertSame(57, KnowledgePoint::where('exam_id', $exam->id)->count(), '法考知识点应扩充至 57 个');

        $stems = Question::where('exam_id', $exam->id)->pluck('stem');
        $this->assertSame($stems->count(), $stems->unique()->count(), '法考题目不得出现重复题干（含跨年份）');

        foreach ([2027, 2026] as $year) {
            $pool = Question::where('exam_id', $exam->id)->where('year', $year)->get();
            $this->assertGreaterThanOrEqual(70, $pool->count(), "法考 {$year} 题池题量不足");
            $byType = $pool->countBy('type');
            $this->assertGreaterThanOrEqual(22, $byType['single'] ?? 0, "法考 {$year} 单选题不足");
            $this->assertGreaterThanOrEqual(4, $byType['multiple'] ?? 0, "法考 {$year} 多选题不足");
            $this->assertGreaterThanOrEqual(4, $byType['judge'] ?? 0, "法考 {$year} 判断题不足");
        }

        foreach (KnowledgePoint::where('exam_id', $exam->id)->get() as $kp) {
            $this->assertGreaterThan(
                0,
                Question::where('exam_id', $exam->id)->whereHas('knowledgePoints', fn ($q) => $q->where('knowledge_points.id', $kp->id))->count(),
                "法考知识点「{$kp->name}」缺少配套题目"
            );
        }
    }
}
