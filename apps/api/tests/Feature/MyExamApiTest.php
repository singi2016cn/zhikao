<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamInterest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 我的学习清单测试（事务回滚）：点击开始学习记录想学的考试，工作台只展示清单内考试。
 */
class MyExamApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('exam_interests')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试。');
        }
    }

    public function test_guest_click_adds_exam_to_my_exams_and_is_isolated(): void
    {
        $exam = Exam::orderBy('id')->firstOrFail();
        $other = Exam::where('id', '!=', $exam->id)->orderBy('id')->firstOrFail();
        $guest = 'guest-myexam-0001';
        $otherGuest = 'guest-myexam-0002';

        $this->withHeader('X-Guest-Id', $guest)->getJson('/api/my-exams')->assertOk()->assertJsonCount(0, 'exams');

        $this->withHeader('X-Guest-Id', $guest)->postJson("/api/exams/{$exam->id}/study-click")->assertStatus(201)->assertJsonPath('created', true);
        $this->withHeader('X-Guest-Id', $guest)->postJson("/api/exams/{$exam->id}/study-click")->assertOk()->assertJsonPath('created', false);

        $list = $this->withHeader('X-Guest-Id', $guest)->getJson('/api/my-exams')->assertOk();
        $this->assertCount(1, $list->json('exams'));
        $this->assertSame($exam->id, $list->json('exams.0.id'));
        $this->assertSame(2, $list->json('exams.0.click_count'));

        // 另一个访客看不到该清单，也看不到记录
        $this->withHeader('X-Guest-Id', $otherGuest)->getJson('/api/my-exams')->assertOk()->assertJsonCount(0, 'exams');

        // 移出清单后不再展示
        $this->withHeader('X-Guest-Id', $guest)->deleteJson("/api/my-exams/{$exam->id}")->assertOk();
        $this->withHeader('X-Guest-Id', $guest)->getJson('/api/my-exams')->assertOk()->assertJsonCount(0, 'exams');

        // 点击另一场考试也只展示已添加的那一场
        $this->withHeader('X-Guest-Id', $guest)->postJson("/api/exams/{$other->id}/study-click")->assertStatus(201);
        $list = $this->withHeader('X-Guest-Id', $guest)->getJson('/api/my-exams')->assertOk();
        $this->assertCount(1, $list->json('exams'));
        $this->assertSame($other->id, $list->json('exams.0.id'));
    }

    public function test_guest_interests_are_merged_into_account_on_register(): void
    {
        $exam = Exam::orderBy('id')->firstOrFail();
        $guest = 'guest-myexam-merge1';

        $this->withHeader('X-Guest-Id', $guest)->postJson("/api/exams/{$exam->id}/study-click")->assertStatus(201);

        $email = 'myexam-'.uniqid().'@example.com';
        $res = $this->withHeader('X-Guest-Id', $guest)->postJson('/api/auth/register', [
            'name' => '清单测试用户',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'guest_id' => $guest,
        ])->assertStatus(201);

        $token = $res->json('token');
        $this->assertNotEmpty($token);

        $list = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/my-exams')->assertOk();
        $this->assertCount(1, $list->json('exams'));
        $this->assertSame($exam->id, $list->json('exams.0.id'));

        // 合并后游客记录归属账号，不再留在游客桶
        $this->assertSame(1, ExamInterest::where('user_id', $res->json('user.id'))->where('exam_id', $exam->id)->count());
        $this->assertSame(0, ExamInterest::whereNull('user_id')->where('guest_id', $guest)->count());
    }
}
