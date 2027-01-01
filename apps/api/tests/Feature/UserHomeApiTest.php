<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Chapter;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 前台首页与动态组卷接口测试（需连接已迁移的 PostgreSQL 库，事务回滚不改数据）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao php artisan test --filter=UserHomeApiTest
 */
class UserHomeApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    public function test_home_returns_exams_and_hot_papers_with_expected_shape(): void
    {
        $res = $this->getJson('/api/home')->assertOk();

        $res->assertJsonStructure([
            'exams' => [['id', 'name', 'category', 'chapters_count', 'kps_count', 'questions_count', 'mastery_avg']],
            'hot_papers' => [['id', 'title', 'kind', 'kind_label', 'question_count', 'total_score', 'duration_min', 'attempts_count', 'exam' => ['id', 'name']]],
            'stats' => ['exams', 'kps', 'questions'],
            'directory' => ['edition', 'note', 'stats' => ['total', 'tech', 'skill', 'admission', 'evaluation', 'online'], 'tracks' => [['key', 'name', 'count', 'types' => [['key', 'name', 'count', 'items']]]]],
        ]);

        $hot = collect($res->json('hot_papers'));
        $this->assertTrue($hot->every(fn ($p) => in_array($p['kind'], ['mock', 'standard', 'diagnostic'], true)), '热门试卷只应包含模拟/标准/诊断卷');
        $this->assertGreaterThan(0, $res->json('stats.exams'));
    }

    public function test_directory_covers_full_national_vocational_qualification_catalog(): void
    {
        if (DirectoryItem::count() === 0) {
            $this->markTestSkipped('职业目录未初始化，请先执行 php artisan db:seed --class=DirectorySeeder');
        }

        $res = $this->getJson('/api/home')->assertOk();
        $dir = $res->json('directory');

        $this->assertSame('国家职业资格目录（2021年版）', $dir['edition']);
        $this->assertSame(73, $dir['stats']['total'], '目录共 73 项（专业技术人员 60 + 技能人员 13）');
        $this->assertSame(60, $dir['stats']['tech']);
        $this->assertSame(13, $dir['stats']['skill']);
        $this->assertSame(45, $dir['stats']['admission']);
        $this->assertSame(28, $dir['stats']['evaluation']);

        $tracks = collect($dir['tracks'])->keyBy('key');
        $this->assertSame(['tech', 'skill'], $tracks->keys()->all());
        $this->assertSame(60, $tracks['tech']['count']);
        $this->assertSame(13, $tracks['skill']['count']);

        // 专业技术人员：准入类 33 项（1-33）、水平评价类 27 项（34-60，含 2026 新增养老服务师）
        $techTypes = collect($tracks['tech']['types'])->keyBy('key');
        $this->assertSame(33, $techTypes['admission']['count']);
        $this->assertSame(27, $techTypes['evaluation']['count']);
        $this->assertSame(range(1, 33), array_column($techTypes['admission']['items'], 'seq'));
        $this->assertSame(range(34, 60), array_column($techTypes['evaluation']['items'], 'seq'));
        $this->assertSame('养老服务师', collect($techTypes['evaluation']['items'])->firstWhere('seq', 60)['name']);

        // 技能人员：准入类 12 项 + 水平评价类 1 项（消防和应急救援人员，拟调整为准入类）
        $skillTypes = collect($tracks['skill']['types'])->keyBy('key');
        $this->assertSame(12, $skillTypes['admission']['count']);
        $this->assertSame(1, $skillTypes['evaluation']['count']);
        $this->assertSame('消防和应急救援人员', $skillTypes['evaluation']['items'][0]['name']);
        $this->assertSame('家畜繁殖员', collect($skillTypes['admission']['items'])->firstWhere('seq', 13)['name']);

        // 已上线的软考中级应挂在「计算机技术与软件专业技术资格」下，并带考试摘要
        $soft = collect($techTypes['evaluation']['items'])->firstWhere('seq', 36);
        $this->assertSame('计算机技术与软件专业技术资格', $soft['name']);
        $this->assertNotNull($soft['exam']);
        $this->assertSame('系统集成项目管理工程师', $soft['exam']['name']);
        $this->assertArrayHasKey('mastery_avg', $soft['exam']);

        // 每个条目都应包含前台展示所需字段
        $allItems = collect($dir['tracks'])->flatMap(fn ($t) => collect($t['types'])->flatMap(fn ($ty) => $ty['items']));
        $this->assertCount(73, $allItems);
        foreach ($allItems as $item) {
            $this->assertNotEmpty($item['name']);
            $this->assertContains($item['type'], ['admission', 'evaluation']);
            $this->assertArrayHasKey('subitems', $item);
            $this->assertArrayHasKey('exam', $item);
        }

        // 独立目录接口与首页数据一致
        $this->getJson('/api/directory')->assertOk()->assertJsonPath('directory.stats.total', 73);
    }

    public function test_hybrid_dynamic_paper_degrades_to_bank_when_ai_is_not_configured(): void
    {
        // 确保处于「未配置 AI」状态
        Setting::query()->where('key', 'ai')->delete();
        putenv('AI_API_KEY=');
        $_ENV['AI_API_KEY'] = '';
        $_SERVER['AI_API_KEY'] = '';

        $exam = Exam::create([
            'name' => '组卷测试考试 '.uniqid(),
            'category' => '职业资格',
            'duration_min' => 60,
            'pass_ratio' => 0.6,
        ]);
        $chapter = Chapter::create(['exam_id' => $exam->id, 'name' => '测试章节', 'position' => 0]);
        $kp = KnowledgePoint::create(['exam_id' => $exam->id, 'chapter_id' => $chapter->id, 'name' => '测试知识点', 'importance' => 3, 'position' => 0]);

        for ($i = 0; $i < 4; $i++) {
            $q = Question::create([
                'exam_id' => $exam->id,
                'chapter_id' => $chapter->id,
                'type' => 'single',
                'difficulty' => 2,
                'stem' => '动态组卷题库题 '.$i,
                'options' => [['key' => 'A', 'text' => '甲'], ['key' => 'B', 'text' => '乙']],
                'answer' => ['A'],
                'source' => 'manual',
            ]);
            $q->knowledgePoints()->sync([$kp->id]);
        }

        // 前台默认请求 source=hybrid；未配置 AI 时不应报错，而是降级为题库组卷
        $res = $this->postJson("/api/exams/{$exam->id}/papers", [
            'kind' => 'targeted',
            'source' => 'hybrid',
        ]);

        $res->assertCreated();
        $paperId = $res->json('paper.id');
        $paper = Paper::findOrFail($paperId);
        $this->assertNotEmpty($paper->question_ids);
        $this->assertSame('bank', $paper->meta['source'] ?? null);
        $this->assertSame('targeted', $paper->kind);

        // 试卷可正常开始作答，做题接口不下发答案
        $start = $this->postJson("/api/papers/{$paper->id}/start")->assertOk();
        $attemptId = $start->json('runner.attempt.id');
        $this->assertNotNull($attemptId);

        $runner = $this->getJson("/api/attempts/{$attemptId}")->assertOk();
        foreach ($runner->json('runner.questions') as $q) {
            $this->assertArrayNotHasKey('answer', $q);
            $this->assertArrayNotHasKey('explanation', $q);
        }

        // 清理：本次事务回滚
        Attempt::where('id', $attemptId)->delete();
    }

    public function test_hot_papers_only_include_showcase_papers_and_track_visitors_own_attempts(): void
    {
        $hotBefore = collect($this->getJson('/api/home')->assertOk()->json('hot_papers'));
        if ($hotBefore->isEmpty()) {
            $this->markTestSkipped('演示数据未初始化（缺少 showcase 热门卷）。');
        }

        $exam = Exam::findOrFail($hotBefore->first()['exam_id']);
        $qids = Question::where('exam_id', $exam->id)->limit(2)->pluck('id')->map(fn ($v) => (int) $v)->all();

        // 某位用户自己组的模拟卷即使已作答，也不应出现在公开的首页热门试卷里，也不应被其他访客看到
        $ownerId = User::where('email', env('DEMO_EMAIL', 'demo@zhikao.local'))->value('id');
        $private = Paper::create([
            'user_id' => $ownerId,
            'exam_id' => $exam->id,
            'title' => '我的模拟卷 · 不应公开',
            'kind' => 'mock',
            'question_ids' => $qids,
            'duration_min' => 30,
            'total_score' => 4,
            'pass_score' => 2.4,
            'score_rule' => ['single' => 2],
            'status' => 'done',
            'meta' => ['source' => 'bank'],
        ]);
        $guest = 'guest-hot-'.bin2hex(random_bytes(6));
        Attempt::create([
            'paper_id' => $private->id,
            'exam_id' => $exam->id,
            'guest_id' => $guest,
            'status' => 'submitted',
            'score' => 2,
            'total_score' => 4,
            'submitted_at' => now(),
        ]);

        $hotIds = collect($this->getJson('/api/home')->assertOk()->json('hot_papers'))->pluck('id')->all();
        $this->assertNotContains($private->id, $hotIds, '用户自己生成的卷不应进入首页热门试卷');

        // 访客在首页点开一份官方热门卷作答：只影响他自己看到的最近成绩，且试卷出现在他的试卷记录里（不可删除）
        $showcase = $hotBefore->first();
        $g2 = 'guest-show-'.bin2hex(random_bytes(6));
        $this->withHeader('X-Guest-Id', $g2);
        $start = $this->postJson("/api/papers/{$showcase['id']}/start")->assertOk();
        $attemptId = $start->json('runner.attempt.id');
        $this->postJson("/api/attempts/{$attemptId}/submit", ['answers' => []])->assertOk();

        $mine = collect($this->getJson('/api/home')->assertOk()->json('hot_papers'))->firstWhere('id', $showcase['id']);
        $this->assertNotNull($mine['latest_submitted']);
        $this->assertFalse($mine['is_owner']);

        $papers = collect($this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $row = $papers->firstWhere('id', $showcase['id']);
        $this->assertNotNull($row, '作答过的公开卷应出现在我的试卷记录中');
        $this->assertFalse($row['is_owner']);
        $this->assertSame($attemptId, $row['latest_submitted']['id']);
        $this->assertNull($papers->firstWhere('id', $private->id), '他人的私有卷不应混入我的试卷记录');

        // 其他访客（无身份）看不到这份作答：仍能看到官方公开展示卷，但看不到他人的私有卷
        $this->flushHeaders();
        $this->defaultHeaders = ['Accept' => 'application/json'];
        $anon = collect($this->getJson('/api/home')->assertOk()->json('hot_papers'))->firstWhere('id', $showcase['id']);
        $this->assertNull($anon['latest_submitted'] ?? null);
        $anonPapers = collect($this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $this->assertNotNull($anonPapers->firstWhere('id', $showcase['id']), '官方展示卷对所有访客公开可见');
        $this->assertFalse($anonPapers->firstWhere('id', $showcase['id'])['is_owner']);
        $this->assertNull($anonPapers->firstWhere('id', $private->id), '他人私有卷不应被匿名访客看到');
        $this->assertTrue($anonPapers->every(fn ($p) => $p['is_owner'] === false && ($p['latest_submitted'] ?? null) === null));
        $this->getJson("/api/attempts/{$attemptId}")->assertNotFound();
    }
}
