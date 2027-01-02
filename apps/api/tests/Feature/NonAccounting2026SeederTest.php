<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Quality\QuestionAuditService;
use Database\Seeders\NonAccounting2026Seeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 非会计重点考试 2026 题池去克隆测试：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=NonAccounting2026SeederTest
 */
class NonAccounting2026SeederTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions')) {
            $this->markTestSkipped('请使用已迁移并导入题库的 PostgreSQL 库运行本测试。');
        }
    }

    public function test_covered_exams_have_independent_2026_pool_without_cross_year_duplicates(): void
    {
        foreach (NonAccounting2026Seeder::FILES as $file) {
            $base = require database_path('seeders/data/exams/'.$file);
            $exam = Exam::where('name', $base['exam']['name'] ?? '')->first();
            $this->assertNotNull($exam, "考试不存在：{$file}");

            $pool2026 = Question::where('exam_id', $exam->id)->where('year', 2026)->with('knowledgePoints')->get();
            $pool2027 = Question::where('exam_id', $exam->id)->where('year', 2027)->get();
            $this->assertNotEmpty($pool2026, "{$exam->name} 缺少 2026 题池");
            $this->assertNotEmpty($pool2027, "{$exam->name} 缺少 2027 题池");

            // 题型下限：标准卷 22 单选 / 4 多选 / 4 判断
            $counts = $pool2026->countBy('type');
            $this->assertGreaterThanOrEqual(22, (int) ($counts['single'] ?? 0), "{$exam->name} 2026 单选不足");
            $this->assertGreaterThanOrEqual(4, (int) ($counts['multiple'] ?? 0), "{$exam->name} 2026 多选不足");
            $this->assertGreaterThanOrEqual(4, (int) ($counts['judge'] ?? 0), "{$exam->name} 2026 判断不足");

            // 跨年题干 0 重复，且 2026 题池内部 0 重复
            $stems2027 = $pool2027->mapWithKeys(fn (Question $q) => [QuestionAuditService::normalizeStem((string) $q->stem) => true])->all();
            $seen2026 = [];
            foreach ($pool2026 as $q) {
                $norm = QuestionAuditService::normalizeStem((string) $q->stem);
                $this->assertArrayNotHasKey($norm, $stems2027, "{$exam->name} 2026 题干与 2027 重复：{$q->stem}");
                $this->assertArrayNotHasKey($norm, $seen2026, "{$exam->name} 2026 题池内题干重复：{$q->stem}");
                $seen2026[$norm] = true;
                $this->assertNotSame('', trim((string) $q->explanation), "{$exam->name} 2026 题目缺解析 #{$q->id}");
                $this->assertGreaterThan(0, $q->knowledgePoints->count(), "{$exam->name} 2026 题目未关联知识点 #{$q->id}");
            }

            // 2026 题池覆盖该考试全部知识点
            $kpIds2026 = $pool2026->flatMap(fn (Question $q) => $q->knowledgePoints->pluck('id'))->unique()->all();
            $allKpIds = $exam->knowledgePoints()->pluck('id')->all();
            $this->assertSame([], array_values(array_diff($allKpIds, $kpIds2026)), "{$exam->name} 2026 题池未覆盖全部知识点");

            // 2026 展示卷（摸底诊断 / 标准模拟）已用新题重建
            foreach ([['diagnostic', 20], ['standard', 30]] as [$kind, $expectedCount]) {
                $paper = Paper::where('exam_id', $exam->id)
                    ->whereNull('user_id')
                    ->whereNull('guest_id')
                    ->where('kind', $kind)
                    ->where('year', 2026)
                    ->get()
                    ->first(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));
                $this->assertNotNull($paper, "{$exam->name} 缺少 2026 {$kind} 展示卷");
                $ids = array_map('intval', $paper->question_ids ?? []);
                $this->assertCount($expectedCount, $ids, "{$exam->name} 2026 {$kind} 题量不正确");
                $this->assertSame(0, Question::whereIn('id', $ids)->where('year', '!=', 2026)->count(), "{$exam->name} 2026 {$kind} 混入了非 2026 题目");
            }
        }
    }

    public function test_seeder_is_idempotent(): void
    {
        $before = Question::where('year', 2026)->whereIn('exam_id', Exam::whereIn('name', [
            '教师资格考试', '建造师', '护士执业资格考试', '执业医师资格考试', '执业药师',
            '经济专业技术资格', '社会工作者职业资格', '监理工程师', '造价工程师',
        ])->pluck('id'))->count();

        $this->seed(NonAccounting2026Seeder::class);

        $after = Question::where('year', 2026)->whereIn('exam_id', Exam::whereIn('name', [
            '教师资格考试', '建造师', '护士执业资格考试', '执业医师资格考试', '执业药师',
            '经济专业技术资格', '社会工作者职业资格', '监理工程师', '造价工程师',
        ])->pluck('id'))->count();

        $this->assertSame($before, $after);
        $this->assertSame(count(NonAccounting2026Seeder::FILES) * 30, $after);
    }
}
