<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\Directory;
use Database\Seeders\CatalogExamSeeder;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;

/**
 * 职业资格目录热度排名与按热度上线的考试档案测试（需连接已迁移并 seed 过的 PostgreSQL 库，事务回滚不改数据）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao php artisan test --filter=CatalogExamProfilesTest
 */
class CatalogExamProfilesTest extends \Tests\TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('directory_items')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    public function test_popularity_ranking_covers_full_directory_and_marks_top_ten_hot(): void
    {
        if (DirectoryItem::count() === 0) {
            $this->markTestSkipped('职业目录未初始化，请先执行 php artisan db:seed --class=DirectorySeeder');
        }

        $this->assertCount(73, DirectorySeeder::POPULARITY, '热度排名应覆盖目录全部 73 项');
        $this->assertSame(73, count(array_unique(DirectorySeeder::POPULARITY)), '热度排名不应重复');

        $this->assertSame(73, DirectoryItem::count());
        $this->assertSame(73, DirectoryItem::whereNotNull('popularity')->count(), '每个目录条目都应有热度排名');

        $pops = DirectoryItem::orderBy('popularity')->pluck('popularity')->map(fn ($v) => (int) $v)->all();
        $this->assertSame(range(1, 73), $pops, '热度排名应为连续的 1..73');

        $hot = DirectoryItem::where('popularity', '<=', Directory::HOT_LIMIT)->orderBy('popularity')->get();
        $this->assertSame(10, $hot->count());
        $this->assertSame(
            ['tech:1', 'tech:2', 'tech:4', 'tech:14', 'tech:22', 'tech:21', 'tech:31', 'tech:38', 'tech:40', 'tech:37'],
            $hot->map(fn (DirectoryItem $i) => "{$i->track}:{$i->seq}")->all(),
            '热度前 10（本批已上线）：教师资格、法律职业资格、注册会计师、建造师、护士执业资格、医生资格、执业药师、会计专业技术资格、经济专业技术资格、社会工作者职业资格'
        );
        $this->assertSame('教师资格', $hot->first()->name);

        // 首页目录接口：每项带 popularity / is_hot，恰好 10 项标记为热门
        $res = $this->getJson('/api/home')->assertOk();
        $items = collect($res->json('directory.tracks'))
            ->flatMap(fn ($t) => $t['types'])
            ->flatMap(fn ($ty) => $ty['items']);

        $this->assertCount(73, $items);
        $this->assertSame(10, $items->where('is_hot', true)->count());
        $this->assertTrue($items->every(fn ($i) => array_key_exists('popularity', $i) && array_key_exists('is_hot', $i)));
        $this->assertSame(1, $items->firstWhere('name', '教师资格')['popularity']);
        $this->assertTrue($items->firstWhere('name', '教师资格')['is_hot']);
        $this->assertTrue($items->firstWhere('name', '会计专业技术资格')['is_hot'], '热度 #8 会计专业技术资格属于热门');
        $this->assertFalse($items->firstWhere('name', '监理工程师')['is_hot'], '热度 #11 监理工程师不属于前 10 热门');
        $this->assertFalse($items->firstWhere('name', '注册建筑师')['is_hot']);

        $online = $items->filter(fn ($i) => $i['exam'] !== null);
        $this->assertGreaterThanOrEqual(11, $online->count(), '已有 10 项新考试 + 软考中级共 11 项上线');
        $this->assertSame($online->count(), $res->json('directory.stats.online'));
    }

    public function test_each_catalog_exam_has_complete_syllabus_questions_and_showcase_papers(): void
    {
        if (DirectoryItem::count() === 0 || Exam::count() === 0) {
            $this->markTestSkipped('演示数据未初始化，请先执行 php artisan migrate:fresh --seed');
        }

        $this->assertNotEmpty(CatalogExamSeeder::FILES);

        $batch1 = [];
        foreach (glob(database_path('seeders/data/catalog_syllabus_batch*.php')) ?: [] as $batchFile) {
            $batch1 = array_merge($batch1, require $batchFile);
        }
        $lastPop = 0;
        $seen = [];

        foreach (CatalogExamSeeder::FILES as $file) {
            $path = database_path('seeders/data/exams/'.$file);
            $this->assertFileExists($path);
            $data = require $path;

            [$track, $seq] = $data['directory'];
            $item = DirectoryItem::where('track', $track)->where('seq', $seq)->first();
            $this->assertNotNull($item, "{$file}: 目录条目 {$track}:{$seq} 不存在");
            $this->assertNotNull($item->popularity, "{$file}: 目录条目缺少热度排名");
            $this->assertGreaterThan($lastPop, $item->popularity, "{$file}: FILES 顺序应与热度排名一致");
            $lastPop = $item->popularity;

            $exam = Exam::where('name', $data['exam']['name'])->first();
            $this->assertNotNull($exam, "{$file}: 考试未上线");
            $this->assertNotContains($exam->id, $seen, '上线考试不应重复');
            $seen[] = $exam->id;

            $this->assertSame('builtin', $exam->source);
            $this->assertSame($item->id, $exam->directory_item_id, "{$file}: 考试应绑定到目录条目 {$track}:{$seq}");
            $this->assertNotEmpty($exam->short_name);
            $this->assertNotEmpty($exam->description);
            $this->assertSame('职业资格考试', $exam->category);

            // 大纲与知识点
            $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();
            $expectedChapterCount = isset($batch1[$exam->name])
                ? count($batch1[$exam->name]['chapters'])
                : ($exam->name === '初级会计专业技术资格' ? 19 : 6);
            $this->assertCount($expectedChapterCount, $chapters, "{$file}: 应为 {$expectedChapterCount} 章大纲");
            foreach ($chapters as $chapter) {
                $this->assertNotEmpty($chapter->name);
                $this->assertNotEmpty($chapter->description);
                $this->assertNotEmpty($chapter->kps, "{$file}: 章节「{$chapter->name}」缺少知识点");
                foreach ($chapter->kps as $kp) {
                    $this->assertNotEmpty($kp->name);
                    $this->assertNotEmpty($kp->summary, "{$file}: 知识点「{$kp->name}」缺少概要");
                    $this->assertContains((int) $kp->importance, [1, 2, 3]);
                }
            }
            $kpCount = KnowledgePoint::where('exam_id', $exam->id)->count();
            $this->assertGreaterThanOrEqual(15, $kpCount, "{$file}: 知识点应不少于 15 个");

            // 题库
            $questions = Question::where('exam_id', $exam->id)->with('knowledgePoints')->get();
            $this->assertGreaterThanOrEqual(30, $questions->count(), "{$file}: 题库应不少于 30 题");
            $this->assertSame($data['exam']['name'], $exam->name);

            $perChapter = [];
            $perKp = [];
            foreach ($questions as $q) {
                $this->assertContains($q->type, ['single', 'multiple', 'judge'], "{$file}: 题型不合法 {$q->type}");
                $this->assertContains((int) $q->difficulty, [1, 2, 3, 4, 5]);
                $this->assertNotEmpty($q->stem);
                $this->assertNotEmpty($q->explanation, "{$file}: 题目 {$q->id} 缺少解析");

                $options = $q->options ?? [];
                $keys = array_column($options, 'key');
                if ($q->type === 'judge') {
                    $this->assertSame(['A', 'B'], $keys, "{$file}: 判断题 {$q->id} 选项应为 A/B");
                } else {
                    $this->assertGreaterThanOrEqual(3, count($options), "{$file}: 题目 {$q->id} 缺少选项");
                    $this->assertSame(range('A', chr(64 + count($options))), $keys, "{$file}: 题目 {$q->id} 选项键应连续");
                }

                $answer = $q->answer ?? [];
                $this->assertNotEmpty($answer, "{$file}: 题目 {$q->id} 缺少答案");
                $this->assertEmpty(array_diff($answer, $keys), "{$file}: 题目 {$q->id} 答案不在选项内");
                if ($q->type === 'single') {
                    $this->assertCount(1, $answer, "{$file}: 单选题 {$q->id} 答案应唯一");
                }
                if ($q->type === 'multiple') {
                    $this->assertGreaterThanOrEqual(2, count($answer), "{$file}: 多选题 {$q->id} 至少两个正确答案");
                }

                $perChapter[$q->chapter_id] = ($perChapter[$q->chapter_id] ?? 0) + 1;
                $this->assertNotEmpty($q->knowledgePoints, "{$file}: 题目 {$q->id} 未关联知识点");
                foreach ($q->knowledgePoints as $kp) {
                    $this->assertSame($exam->id, (int) $kp->exam_id);
                    $perKp[$kp->id] = ($perKp[$kp->id] ?? 0) + 1;
                }
            }

            foreach ($chapters as $chapter) {
                $this->assertGreaterThan(0, $perChapter[$chapter->id] ?? 0, "{$file}: 章节「{$chapter->name}」没有题目");
            }
            foreach (KnowledgePoint::where('exam_id', $exam->id)->get() as $kp) {
                $this->assertGreaterThan(0, $perKp[$kp->id] ?? 0, "{$file}: 知识点「{$kp->name}」没有题目");
            }

            // 公开展示卷：2027 / 2026 两年 × 诊断 + 标准共 4 张，公共桶、标记 showcase、100% 取自当年题库
            $showcases = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->orderBy('id')
                ->get()
                ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false))
                ->values();

            $specs = collect();
            foreach ([2027, 2026] as $year) {
                foreach ([['diagnostic', '摸底诊断卷'], ['standard', '标准模拟卷']] as [$kind, $suffix]) {
                    $specs->push([
                        'kind' => $kind,
                        'year' => $year,
                        'title' => $exam->short_name.' · '.$year.' '.$suffix,
                    ]);
                }
            }
            $this->assertCount(4, $showcases, "{$file}: 应有 2027/2026 两年共 4 张公开展示卷");
            $this->assertSame(
                $specs->pluck('title')->sort()->values()->all(),
                $showcases->pluck('title')->sort()->values()->all(),
                "{$file}: 展示卷标题应为两年份 × 诊断/标准"
            );

            foreach ($specs as $spec) {
                $paper = $showcases->firstWhere('title', $spec['title']);
                $this->assertNotNull($paper, "{$file}: 展示卷「{$spec['title']}」未生成");
                $this->assertSame($spec['kind'], $paper->kind);
                $this->assertSame($spec['year'], (int) $paper->year);
                $expectedCount = array_sum(app(PaperService::class)->defaultCounts($spec['kind']));
                $this->assertCount($expectedCount, $paper->question_ids ?? [], "{$file}: 展示卷「{$spec['title']}」题量不符");
                $this->assertSame('bank', $paper->meta['source'] ?? null);
                $this->assertTrue((bool) ($paper->meta['showcase'] ?? false));
                $this->assertGreaterThan(0, (float) $paper->total_score);
                $this->assertGreaterThan(0, (int) $paper->duration_min);

                $inBank = Question::where('exam_id', $exam->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
                $this->assertEmpty(array_diff(array_map('intval', $paper->question_ids), $inBank), "{$file}: 展示卷含非本考试题目");

                $qYears = Question::whereIn('id', $paper->question_ids ?? [])->pluck('year')->map(fn ($v) => (int) $v)->unique()->values()->all();
                $this->assertSame([$spec['year']], $qYears, "{$file}: 展示卷「{$spec['title']}」应 100% 取自当年题库");
            }
        }

        $this->assertCount(count(CatalogExamSeeder::FILES), array_unique($seen));
    }

    public function test_home_exams_and_hot_papers_follow_popularity_order(): void
    {
        if (DirectoryItem::count() === 0 || Exam::count() === 0) {
            $this->markTestSkipped('演示数据未初始化，请先执行 php artisan migrate:fresh --seed');
        }

        // 期望顺序：有目录项的按热度排名，无目录项的排最后，同排名按考试 id
        $expected = Exam::with('directoryItem:id,popularity')
            ->get()
            ->sortBy(fn (Exam $e) => [$e->directoryItem?->popularity ?? PHP_INT_MAX, $e->id])
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        $home = $this->getJson('/api/home')->assertOk();
        $homeExamIds = collect($home->json('exams'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertSame($expected, $homeExamIds, '首页考试应按报考热度排序');

        $indexExamIds = collect($this->getJson('/api/exams')->assertOk()->json('exams'))->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertSame($expected, $indexExamIds, '考试列表接口应与首页顺序一致');

        $teacher = Exam::where('name', '教师资格考试')->firstOrFail();
        $this->assertSame($teacher->id, $homeExamIds[0], '教师资格考试热度 #1，应排在首位');

        // 热门试卷：最多 6 张、每场考试至多一张、按考试热度排序、全部为公共 showcase 卷
        $hot = collect($home->json('hot_papers'));
        $this->assertSame(6, $hot->count(), '热门试卷应满 6 张');
        $this->assertSame($hot->count(), $hot->pluck('exam_id')->unique()->count(), '每场考试在首页只展示一张热门卷');

        $hotPops = $hot->map(fn ($p) => Exam::with('directoryItem')->findOrFail($p['exam_id'])->directoryItem?->popularity ?? PHP_INT_MAX)->all();
        $sorted = $hotPops;
        sort($sorted);
        $this->assertSame($sorted, $hotPops, '热门试卷应按对应考试的报考热度排序');
        $this->assertSame($teacher->id, (int) $hot->first()['exam_id']);

        foreach ($hot as $row) {
            $this->assertFalse($row['is_owner']);
            $this->assertContains($row['kind'], ['mock', 'standard', 'diagnostic']);
            $paper = Paper::findOrFail($row['id']);
            $this->assertNull($paper->user_id, '热门卷不应属于任何用户');
            $this->assertNull($paper->guest_id, '热门卷不应属于任何游客');
            $this->assertTrue((bool) ($paper->meta['showcase'] ?? false));
        }
    }

    public function test_anonymous_visitor_can_take_a_showcase_paper_without_answer_leakage(): void
    {
        $teacher = Exam::where('name', '教师资格考试')->first();
        if (! $teacher) {
            $this->markTestSkipped('教师资格考试尚未上线，请先执行 php artisan migrate:fresh --seed');
        }

        $guest = 'guest-catalog-'.bin2hex(random_bytes(5));
        $this->withHeader('X-Guest-Id', $guest);

        $papers = collect($this->getJson("/api/exams/{$teacher->id}/papers")->assertOk()->json('papers'));
        $this->assertGreaterThanOrEqual(2, $papers->count(), '模拟考试页应能看到官方展示卷');

        $standard = $papers->firstWhere('kind', 'standard');
        $this->assertNotNull($standard, '应有标准模拟展示卷');
        $this->assertFalse($standard['is_owner']);
        $this->assertTrue((bool) ($standard['meta']['showcase'] ?? false));
        $this->assertSame(30, $standard['question_count']);
        $this->assertNull($standard['latest_submitted']);
        $this->assertNull($standard['active_attempt']);

        // 开始作答：作答中的题目不下发正确答案与解析
        $start = $this->postJson("/api/papers/{$standard['id']}/start")->assertOk();
        $attemptId = $start->json('runner.attempt.id');
        $this->assertNotNull($attemptId);

        $runner = $this->getJson("/api/attempts/{$attemptId}")->assertOk();
        $this->assertSame('in_progress', $runner->json('status'));
        $questions = collect($runner->json('runner.questions'));
        $this->assertCount(30, $questions);
        foreach ($questions as $q) {
            $this->assertArrayNotHasKey('answer', $q, '作答中不应下发正确答案');
            $this->assertArrayNotHasKey('explanation', $q, '作答中不应下发解析');
            $this->assertNotEmpty($q['options']);
        }

        // 用数据库中的正确答案全部答对后交卷，应得到满分报告
        $keys = Question::whereIn('id', $questions->pluck('id')->all())->get()->mapWithKeys(fn (Question $q) => [$q->id => ['answer' => $q->answer]])->all();
        $submit = $this->postJson("/api/attempts/{$attemptId}/submit", ['answers' => $keys])->assertOk();
        $this->assertSame('submitted', $submit->json('status'));
        $report = $submit->json('report');
        $this->assertSame($attemptId, $report['attempt']['id']);
        $this->assertSame('submitted', $report['attempt']['status']);
        $this->assertSame($standard['total_score'], $report['attempt']['total_score']);
        $this->assertSame($report['attempt']['total_score'], $report['attempt']['score']);
        $this->assertSame(30, $report['attempt']['correct_count']);
        $this->assertSame(0, $report['attempt']['wrong_count']);
        $this->assertCount(30, $report['questions']);
        $this->assertNotEmpty($report['questions'][0]['answer']);
        $this->assertNotEmpty($report['questions'][0]['explanation']);

        // 交卷后可通过 report 接口复查，并出现在我自己的试卷记录里（记录已有成绩）
        $this->getJson("/api/attempts/{$attemptId}")->assertOk()->assertJsonPath('status', 'submitted');
        $mine = collect($this->getJson("/api/exams/{$teacher->id}/papers")->assertOk()->json('papers'))->firstWhere('id', $standard['id']);
        $this->assertNotNull($mine);
        $this->assertSame($attemptId, $mine['latest_submitted']['id']);

        // 另一位访客看不到这次作答
        $this->flushHeaders();
        $this->defaultHeaders = ['Accept' => 'application/json'];
        $other = collect($this->getJson("/api/exams/{$teacher->id}/papers")->assertOk()->json('papers'))->firstWhere('id', $standard['id']);
        $this->assertNotNull($other, '官方展示卷对所有访客公开');
        $this->assertNull($other['latest_submitted']);
        $this->getJson("/api/attempts/{$attemptId}")->assertNotFound();
    }
}
