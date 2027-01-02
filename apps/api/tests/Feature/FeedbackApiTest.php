<?php

namespace Tests\Feature;

use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\Feedbacks\Pages\ViewFeedback;
use App\Mail\FeedbackReplyMail;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 用户反馈（前台提交 → 本地库存储 → 管理后台查看 / 状态流转）测试：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=FeedbackApiTest
 */
class FeedbackApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('feedbacks')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试。');
        }

        Storage::fake('public');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'bug',
            'description' => '交卷按钮点击后没有反应，页面卡在加载中',
            'contact' => 'tester@example.com',
            'context' => json_encode([
                'url' => 'http://127.0.0.1:3000/run/123?from=mock',
                'path' => '/run/123?from=mock',
                'title' => '模拟考试作答 - 知考',
                'theme' => 'dark',
                'user_agent' => 'Mozilla/5.0 Test',
                'viewport' => '1440x900',
                'screen' => '1920x1080',
                'recent_errors' => ['TypeError: xxx is undefined'],
                'evil_extra' => 'should-be-removed',
            ], JSON_UNESCAPED_UNICODE),
        ], $overrides);
    }

    public function test_guest_can_submit_with_context_and_images(): void
    {
        $res = $this->post('/api/feedback', $this->payload([
            'images' => [
                UploadedFile::fake()->image('auto.jpg', 800, 600),
                UploadedFile::fake()->image('manual.png', 640, 480),
            ],
        ]), ['X-Guest-Id' => 'guest-feedback-test-01']);

        $res->assertCreated()->assertJson(['ok' => true]);
        $id = $res->json('id');

        $fb = Feedback::findOrFail($id);
        $this->assertSame('bug', $fb->type);
        $this->assertSame('open', $fb->status);
        $this->assertNull($fb->user_id);
        $this->assertSame('guest-feedback-test-01', $fb->guest_id);
        $this->assertSame('/run/123?from=mock', $fb->context['path']);
        $this->assertArrayNotHasKey('evil_extra', $fb->context);
        $this->assertCount(2, $fb->images);

        foreach ($fb->images as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_logged_in_user_identity_is_recorded_from_token(): void
    {
        $user = User::create([
            'name' => '反馈用户',
            'email' => 'feedback-user-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => false,
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $res = $this->post('/api/feedback', $this->payload([
            'type' => 'suggestion',
            'description' => '希望错题本能按章节筛选',
        ]), [
            'Authorization' => 'Bearer '.$token,
            'X-Guest-Id' => 'should-not-override-user',
        ]);

        $res->assertCreated();
        $fb = Feedback::findOrFail($res->json('id'));
        $this->assertSame($user->id, $fb->user_id);
        $this->assertNull($fb->guest_id);
        $this->assertSame([], $fb->images);
    }

    public function test_validation_rejects_invalid_input(): void
    {
        $this->postJson('/api/feedback', ['type' => 'bug', 'description' => '短'])->assertStatus(422);
        $this->postJson('/api/feedback', ['type' => 'other', 'description' => '有效长度的描述'])->assertStatus(422);
        $this->post('/api/feedback', $this->payload([
            'images' => [UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')],
        ]))->assertStatus(422);
        $this->post('/api/feedback', $this->payload([
            'images' => array_fill(0, 6, UploadedFile::fake()->image('a.jpg', 100, 100)),
        ]))->assertStatus(422);
    }

    public function test_admin_can_view_restore_and_resolve_feedback(): void
    {
        $admin = User::create([
            'name' => '管理员',
            'email' => 'fb-admin-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        $res = $this->post('/api/feedback', $this->payload([
            'images' => [UploadedFile::fake()->image('auto.jpg', 800, 600)],
        ]), ['X-Guest-Id' => 'guest-feedback-test-02']);
        $fb = Feedback::findOrFail($res->json('id'));

        $this->actingAs($admin);

        $this->get(FeedbackResource::getUrl('index'))->assertOk()->assertSee('交卷按钮点击后');
        $this->get(FeedbackResource::getUrl('view', ['record' => $fb]))
            ->assertOk()
            ->assertSee('/run/123?from=mock')
            ->assertSee('还原现场（原页面）');

        Livewire::test(ViewFeedback::class, ['record' => $fb->getRouteKey()])
            ->callAction('startProcessing');
        $this->assertSame('processing', $fb->fresh()->status);

        Livewire::test(ViewFeedback::class, ['record' => $fb->getRouteKey()])
            ->callAction('resolve', ['admin_note' => '已在交卷逻辑修复按钮防抖，并补充重试提示']);
        $fb->refresh();
        $this->assertSame('resolved', $fb->status);
        $this->assertNotNull($fb->resolved_at);
        $this->assertStringContainsString('防抖', $fb->admin_note);

        Livewire::test(ViewFeedback::class, ['record' => $fb->getRouteKey()])
            ->callAction('reopen');
        $this->assertSame('open', $fb->fresh()->status);
    }

    public function test_resolve_sends_reply_mail_when_contact_is_email(): void
    {
        Mail::fake();

        $admin = User::create([
            'name' => '管理员',
            'email' => 'fb-reply-admin-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        $res = $this->post('/api/feedback', $this->payload([
            'contact' => 'reply-me@example.com',
            'description' => '模拟考试提交后成绩页面偶尔空白',
        ]), ['X-Guest-Id' => 'guest-feedback-reply-01']);
        $fb = Feedback::findOrFail($res->json('id'));

        $this->actingAs($admin);

        Livewire::test(ViewFeedback::class, ['record' => $fb->getRouteKey()])
            ->callAction('resolve', [
                'admin_note' => '已修复成绩页空数据时的渲染异常，并补充了兜底提示。',
                'notify_user' => true,
            ]);

        $fb->refresh();
        $this->assertSame('resolved', $fb->status);
        $this->assertNotNull($fb->replied_at);

        Mail::assertSent(FeedbackReplyMail::class, function (FeedbackReplyMail $mail) use ($fb) {
            return $mail->hasTo('reply-me@example.com') && $mail->feedback->id === $fb->id;
        });

        $html = (new FeedbackReplyMail($fb))->render();
        $this->assertStringContainsString('已修复成绩页空数据时的渲染异常', $html);
        $this->assertStringContainsString('模拟考试提交后成绩页面偶尔空白', $html);

        // 联系方式不是邮箱时不发送邮件
        $res2 = $this->post('/api/feedback', $this->payload([
            'contact' => 'QQ 12345678',
            'description' => '希望增加错题导出功能',
            'type' => 'suggestion',
        ]), ['X-Guest-Id' => 'guest-feedback-reply-02']);
        $fb2 = Feedback::findOrFail($res2->json('id'));
        $this->assertNull($fb2->replyEmail());

        Livewire::test(ViewFeedback::class, ['record' => $fb2->getRouteKey()])
            ->callAction('resolve', ['admin_note' => '已加入待办', 'notify_user' => true]);

        Mail::assertSent(FeedbackReplyMail::class, 1);
        $this->assertNull($fb2->fresh()->replied_at);
    }

    public function test_prune_command_removes_old_resolved_feedbacks_and_orphan_images(): void
    {
        $disk = Storage::disk('public');
        $disk->put('feedbacks/202601/old.jpg', 'old');
        $disk->put('feedbacks/202601/orphan.jpg', 'orphan');
        $disk->put('feedbacks/202601/fresh.jpg', 'fresh');

        // 超过一天的孤儿文件才会被清理
        touch($disk->path('feedbacks/202601/orphan.jpg'), now()->subDays(3)->getTimestamp());

        $old = Feedback::create([
            'type' => 'bug',
            'status' => 'resolved',
            'description' => '历史已处理反馈',
            'images' => ['feedbacks/202601/old.jpg'],
            'resolved_at' => now()->subDays(200),
        ]);
        $pending = Feedback::create([
            'type' => 'bug',
            'status' => 'open',
            'description' => '尚未处理的反馈',
        ]);

        $this->artisan('feedback:prune')->assertSuccessful();

        $this->assertDatabaseMissing('feedbacks', ['id' => $old->id]);
        $this->assertDatabaseHas('feedbacks', ['id' => $pending->id]);
        $disk->assertMissing('feedbacks/202601/old.jpg');
        $disk->assertMissing('feedbacks/202601/orphan.jpg');
        $disk->assertExists('feedbacks/202601/fresh.jpg');
    }
}
