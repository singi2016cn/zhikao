<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Chapter;
use App\Models\Exam;
use App\Models\KpState;
use App\Models\KnowledgePoint;
use App\Models\Mistake;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * 前台账号与「匿名访客 + 登录合并」测试（需连接已迁移的 PostgreSQL 库，事务回滚不改数据）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=AuthApiTest
 */
class AuthApiTest extends \Tests\TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }
    }

    // ---------------------------------------------------------------- helpers

    private function asGuest(?string $guestId, ?string $token = null): static
    {
        $this->defaultHeaders = ['Accept' => 'application/json'];
        if ($guestId !== null) {
            $this->defaultHeaders['X-Guest-Id'] = $guestId;
        }
        if ($token !== null) {
            $this->defaultHeaders['Authorization'] = 'Bearer '.$token;
        }

        return $this;
    }

    /**
     * 建一场带题库的小考试：1 章 1 知识点 2 道单选（每题 2 分，答案均为 A），保证每份章节练习都抽到这两题。
     *
     * @return array{0: Exam, 1: Chapter, 2: KnowledgePoint}
     */
    private function makeExam(): array
    {
        $exam = Exam::create([
            'name' => '账号测试考试 '.uniqid(),
            'category' => '职业资格',
            'duration_min' => 60,
            'pass_ratio' => 0.6,
        ]);
        $chapter = Chapter::create(['exam_id' => $exam->id, 'name' => '测试章节', 'position' => 0]);
        $kp = KnowledgePoint::create(['exam_id' => $exam->id, 'chapter_id' => $chapter->id, 'name' => '测试知识点', 'importance' => 3, 'position' => 0]);

        for ($i = 0; $i < 2; $i++) {
            $q = Question::create([
                'exam_id' => $exam->id,
                'chapter_id' => $chapter->id,
                'type' => 'single',
                'difficulty' => 2,
                'stem' => '账号测试题 '.$i,
                'options' => [['key' => 'A', 'text' => '甲'], ['key' => 'B', 'text' => '乙']],
                'answer' => ['A'],
                'source' => 'manual',
            ]);
            $q->knowledgePoints()->sync([$kp->id]);
        }

        return [$exam, $chapter, $kp];
    }

    private function createChapterPaper(Exam $exam, Chapter $chapter, int $count = 2): int
    {
        return $this->postJson("/api/exams/{$exam->id}/papers", [
            'kind' => 'chapter',
            'source' => 'bank',
            'chapter_ids' => [$chapter->id],
            'counts' => ['single' => $count],
        ])->assertCreated()->json('paper.id');
    }

    /**
     * 开始并提交一份试卷；$wrong 为答错的题目索引（从 0 开始），其余答对。
     */
    private function startAndSubmit(int $paperId, array $wrong = []): int
    {
        $start = $this->postJson("/api/papers/{$paperId}/start")->assertOk();
        $attemptId = $start->json('runner.attempt.id');
        $questions = $start->json('runner.questions');

        $answers = [];
        foreach ($questions as $i => $q) {
            $answers[(string) $q['id']] = ['answer' => in_array($i, $wrong, true) ? ['B'] : ['A']];
        }

        $this->postJson("/api/attempts/{$attemptId}/submit", ['answers' => $answers])->assertOk();

        return (int) $attemptId;
    }

    private function register(string $email, array $extra = []): TestResponse
    {
        return $this->postJson('/api/auth/register', array_merge([
            'name' => '测试考生',
            'email' => $email,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $extra));
    }

    // ---------------------------------------------------------------- tests

    public function test_register_login_logout_flow(): void
    {
        $this->asGuest(null);

        // 注册
        $res = $this->register('u1-'.uniqid().'@example.com')->assertCreated();
        $res->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'is_admin'], 'merged' => ['attempts', 'papers', 'mistakes', 'kp_states']]);
        $this->assertFalse($res->json('user.is_admin'));
        $token = $res->json('token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('users', ['email' => $res->json('user.email'), 'is_admin' => false]);

        // 重复注册、两次密码不一致
        $this->register($res->json('user.email'))->assertStatus(422);
        $this->postJson('/api/auth/register', [
            'email' => 'u2-'.uniqid().'@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret124',
        ])->assertStatus(422);

        // me：带 token 返回用户，不带返回 null
        $this->asGuest(null, $token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', $res->json('user.email'));
        $this->asGuest(null)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user', null);

        // 密码错误 422，正确 200
        $this->postJson('/api/auth/login', ['email' => $res->json('user.email'), 'password' => 'wrong-pass'])->assertStatus(422);
        $login = $this->postJson('/api/auth/login', ['email' => $res->json('user.email'), 'password' => 'secret123'])->assertOk();
        $secondToken = $login->json('token');
        $this->assertNotEmpty($secondToken);

        // 登出后该 token 失效，另一枚 token 不受影响
        $this->asGuest(null, $secondToken)->postJson('/api/auth/logout')->assertOk();
        $this->asGuest(null, $secondToken)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user', null);
        $this->asGuest(null, $token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', $res->json('user.email'));
    }

    public function test_guest_data_is_isolated_between_browsers_and_logged_in_users(): void
    {
        $this->asGuest(null);
        [$exam, $chapter, $kp] = $this->makeExam();
        $g1 = 'guest-a-'.bin2hex(random_bytes(6));
        $g2 = 'guest-b-'.bin2hex(random_bytes(6));

        // 访客 A 组卷并作答（第 1 题答错）
        $this->asGuest($g1);
        $paperA = $this->createChapterPaper($exam, $chapter);
        $attemptA = $this->startAndSubmit($paperA, wrong: [0]);

        $this->assertDatabaseHas('papers', ['id' => $paperA, 'guest_id' => $g1, 'user_id' => null]);
        $this->assertDatabaseHas('attempts', ['id' => $attemptA, 'guest_id' => $g1, 'user_id' => null]);
        $this->assertDatabaseHas('mistakes', ['exam_id' => $exam->id, 'guest_id' => $g1, 'wrong_count' => 1]);
        $this->assertDatabaseHas('kp_states', ['exam_id' => $exam->id, 'knowledge_point_id' => $kp->id, 'guest_id' => $g1]);

        // 访客 A 能看到自己的试卷与作答
        $listA = $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers');
        $this->assertSame([$paperA], array_column($listA, 'id'));
        $this->assertSame($attemptA, $listA[0]['latest_submitted']['id']);
        $this->getJson("/api/attempts/{$attemptA}")->assertOk()->assertJsonPath('status', 'submitted');
        $dashA = $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk();
        $this->assertSame(1, $dashA->json('attempts_count'));
        $this->assertSame(1, $dashA->json('mistakes.open'));
        $this->assertGreaterThan(0, $dashA->json('mastery.avg'));

        // 访客 B 看不到任何 A 的数据
        $this->asGuest($g2);
        $this->assertSame([], $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $this->getJson("/api/attempts/{$attemptA}")->assertNotFound();
        $this->postJson("/api/attempts/{$attemptA}/submit")->assertNotFound();
        $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk()
            ->assertJsonPath('attempts_count', 0)
            ->assertJsonPath('mistakes.open', 0)
            ->assertJsonPath('mastery.avg', 0);
        $this->getJson("/api/exams/{$exam->id}/mistakes")->assertOk()->assertJsonPath('stats.total', 0);
        $this->getJson("/api/exams/{$exam->id}/mastery")->assertOk()->assertJsonPath('summary.mastered', 0);

        // 访客 B 自己组卷不受影响，也删不掉 A 的试卷
        $paperB = $this->createChapterPaper($exam, $chapter);
        $this->assertNotSame($paperA, $paperB);
        $this->asGuest($g1)->deleteJson("/api/papers/{$paperB}")->assertNotFound();
        $this->asGuest($g1)->getJson("/api/exams/{$exam->id}/papers")->assertJsonCount(1, 'papers');

        // 无任何身份标识的请求（公共桶）与登录用户都看不到访客数据
        $this->asGuest(null);
        $this->assertSame([], $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $this->getJson("/api/attempts/{$attemptA}")->assertNotFound();

        $u = $this->register('u-'.uniqid().'@example.com')->assertCreated();
        $this->asGuest(null, $u->json('token'));
        $this->assertSame([], $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk()->assertJsonPath('attempts_count', 0);
        $this->assertNull(KpState::where('user_id', $u->json('user.id'))->where('exam_id', $exam->id)->first());
    }

    public function test_guest_summary_and_register_merges_guest_progress(): void
    {
        $this->asGuest(null);
        [$exam, $chapter, $kp] = $this->makeExam();
        $g = 'guest-merge-'.bin2hex(random_bytes(6));

        $this->asGuest($g);
        $paperA = $this->createChapterPaper($exam, $chapter);
        $attemptA = $this->startAndSubmit($paperA, wrong: [0]);
        $paperB = $this->createChapterPaper($exam, $chapter);
        $this->startAndSubmit($paperB, wrong: []);

        // 登录 / 注册页的「本浏览器有 n 份作答记录」提示数据
        $summary = $this->getJson('/api/auth/guest-summary')->assertOk();
        $this->assertSame(2, $summary->json('attempts'));
        $this->assertSame(2, $summary->json('papers'));
        $this->assertSame(1, $summary->json('mistakes'));
        $this->assertSame(1, $summary->json('kps'));
        $this->assertNotNull($summary->json('last_attempt_at'));
        $this->asGuest(null)->getJson('/api/auth/guest-summary')->assertOk()->assertJsonPath('attempts', 0);

        // 注册时带上 guest_id → 自动合并
        $this->asGuest(null);
        $email = 'merge-'.uniqid().'@example.com';
        $res = $this->register($email, ['guest_id' => $g])->assertCreated();
        $this->assertSame(2, $res->json('merged.attempts'));
        $this->assertSame(2, $res->json('merged.papers'));
        $this->assertSame(1, $res->json('merged.mistakes'));
        $this->assertSame(1, $res->json('merged.kp_states'));
        $token = $res->json('token');
        $userId = $res->json('user.id');

        // 数据已归属到新账号
        $this->assertDatabaseHas('attempts', ['id' => $attemptA, 'user_id' => $userId, 'guest_id' => null]);
        $this->assertDatabaseHas('papers', ['id' => $paperA, 'user_id' => $userId, 'guest_id' => null]);
        $this->assertSame(0, Attempt::where('guest_id', $g)->count());
        $this->assertSame(0, Paper::where('guest_id', $g)->count());
        $this->assertSame(0, Mistake::where('guest_id', $g)->count());
        $this->assertSame(0, KpState::where('guest_id', $g)->count());

        // 登录后视角：试卷记录、掌握度、错题都在
        $this->asGuest(null, $token);
        $papers = $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers');
        $this->assertEqualsCanonicalizing([$paperA, $paperB], array_column($papers, 'id'));
        $dash = $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk();
        $this->assertSame(2, $dash->json('attempts_count'));
        $this->assertSame(1, $dash->json('mistakes.open'));
        $this->assertGreaterThan(0, $dash->json('mastery.avg'));
        $this->getJson("/api/attempts/{$attemptA}")->assertOk()->assertJsonPath('status', 'submitted');

        // 合并后原访客身份不再持有数据，其他浏览器也看不到
        $this->asGuest($g);
        $this->assertSame([], $this->getJson("/api/exams/{$exam->id}/papers")->assertOk()->json('papers'));
        $this->getJson("/api/attempts/{$attemptA}")->assertNotFound();
        $this->getJson('/api/auth/guest-summary')->assertOk()->assertJsonPath('attempts', 0);
    }

    public function test_login_merges_guest_progress_into_existing_account(): void
    {
        $this->asGuest(null);
        [$exam, $chapter, $kp] = $this->makeExam();
        $email = 'merge2-'.uniqid().'@example.com';
        $reg = $this->register($email)->assertCreated();
        $token = $reg->json('token');
        $userId = $reg->json('user.id');

        // 账号里先做一份卷：第 1 题答错
        $this->asGuest(null, $token);
        $paper1 = $this->createChapterPaper($exam, $chapter);
        $this->startAndSubmit($paper1, wrong: [0]);

        $state1 = KpState::where('user_id', $userId)->where('exam_id', $exam->id)->where('knowledge_point_id', $kp->id)->firstOrFail();
        $this->assertSame(2, $state1->attempts);
        $this->assertSame(1, $state1->correct);
        $this->assertSame(1, Mistake::where('user_id', $userId)->where('exam_id', $exam->id)->firstOrFail()->wrong_count);

        // 同一浏览器以游客身份再做一份卷：两题都错
        $g = 'guest-login-'.bin2hex(random_bytes(6));
        $this->asGuest($g);
        $paper2 = $this->createChapterPaper($exam, $chapter);
        $attempt2 = $this->startAndSubmit($paper2, wrong: [0, 1]);

        // 未登录时的账号数据不受影响（仍是 1 份）
        $this->asGuest(null, $token);
        $this->assertSame(1, $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk()->json('attempts_count'));

        // 登录时带 guest_id → 合并
        $this->asGuest(null);
        $login = $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'secret123', 'guest_id' => $g])->assertOk();
        $this->assertSame(1, $login->json('merged.attempts'));
        $this->assertSame(1, $login->json('merged.papers'));
        $token2 = $login->json('token');

        $this->asGuest(null, $token2);
        $this->assertSame(2, $this->getJson("/api/dashboard?exam_id={$exam->id}")->assertOk()->json('attempts_count'));
        $this->getJson("/api/attempts/{$attempt2}")->assertOk()->assertJsonPath('status', 'submitted');

        // 错题合并：同一题累加次数（1 + 1 = 2），新错的题新增一条
        $mistakes = Mistake::where('user_id', $userId)->where('exam_id', $exam->id)->get()->keyBy('question_id');
        $this->assertCount(2, $mistakes);
        $firstQ = Question::where('exam_id', $exam->id)->where('stem', '账号测试题 0')->firstOrFail();
        $this->assertSame(2, $mistakes[$firstQ->id]->wrong_count);
        $this->assertSame('open', $mistakes[$firstQ->id]->status);

        // 掌握度合并：作答证据累加（2 + 2 = 4 次，答对 1 次），掌握度按合并后的证据重算
        $state = KpState::where('user_id', $userId)->where('exam_id', $exam->id)->where('knowledge_point_id', $kp->id)->firstOrFail();
        $this->assertSame(4, $state->attempts);
        $this->assertSame(1, $state->correct);
        $this->assertSame(0, $state->correct_streak);
        $this->assertSame('weak', $state->level);
        $this->assertLessThan((float) $state1->mastery, (float) $state->mastery, '合并后多了两次答错，掌握度应低于合并前');
        $this->assertGreaterThan(0, (float) $state->mastery);
    }

    public function test_merge_keeps_users_in_progress_attempt_when_guest_has_one_on_same_paper(): void
    {
        $this->asGuest(null);
        [$exam, $chapter] = $this->makeExam();
        $email = 'merge3-'.uniqid().'@example.com';
        $reg = $this->register($email)->assertCreated();
        $token = $reg->json('token');
        $userId = $reg->json('user.id');

        // 账号开始做一份卷（未交卷）
        $this->asGuest(null, $token);
        $paper = $this->createChapterPaper($exam, $chapter);
        $mineAttempt = $this->postJson("/api/papers/{$paper}/start")->assertOk()->json('runner.attempt.id');

        // 同一浏览器游客也点开了同一份热门卷（未交卷）
        $g = 'guest-progress-'.bin2hex(random_bytes(6));
        $this->asGuest($g);
        $guestAttempt = $this->postJson("/api/papers/{$paper}/start")->assertOk()->json('runner.attempt.id');
        $this->assertNotSame($mineAttempt, $guestAttempt);

        // 登录合并：保留账号原来的进行中作答，丢弃游客这份未完成的
        $this->asGuest(null);
        $login = $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'secret123', 'guest_id' => $g])->assertOk();
        $this->assertSame(0, $login->json('merged.attempts'));

        $this->assertDatabaseMissing('attempts', ['id' => $guestAttempt]);
        $this->assertDatabaseHas('attempts', ['id' => $mineAttempt, 'user_id' => $userId, 'guest_id' => null]);
        $this->assertSame(1, Attempt::where('paper_id', $paper)->where('status', 'in_progress')->count());
    }
}
