<?php

namespace Tests\Feature;

use App\Mail\ExamSubscriptionMail;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\ExamSubscription;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 订阅邮件闭环测试：确认邮件、退订链接、临近考试提醒（幂等）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=SubscriptionMailTest
 */
class SubscriptionMailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasColumn('exam_subscriptions', 'unsubscribe_token')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（需已执行最新迁移）。');
        }
    }

    public function test_welcome_mail_is_sent_once_on_first_subscribe(): void
    {
        Mail::fake();

        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $exam = Exam::where('directory_item_id', $item->id)->orderBy('id')->firstOrFail();

        $payload = [
            'email' => 'Welcome.Test@Example.com',
            'directory_item_id' => $item->id,
            'exam_id' => $exam->id,
        ];

        $first = $this->postJson('/api/subscriptions', $payload)
            ->assertCreated()
            ->assertJson(['ok' => true, 'already' => false, 'mail_sent' => true]);

        $sub = ExamSubscription::findOrFail($first->json('subscription.id'));
        $this->assertNotEmpty($sub->unsubscribe_token);

        Mail::assertSent(ExamSubscriptionMail::class, function (ExamSubscriptionMail $mail) use ($exam) {
            return $mail->hasTo('welcome.test@example.com')
                && $mail->kind === 'welcome'
                && $mail->examName() === $exam->name;
        });

        // 邮件正文包含退订链接
        $html = (new ExamSubscriptionMail($sub->load(['directoryItem', 'exam']), 'welcome'))->render();
        $this->assertStringContainsString('退订', $html);
        $this->assertStringContainsString($sub->unsubscribe_token, $html);

        // 重复提交幂等，不重复发信
        $this->postJson('/api/subscriptions', $payload)
            ->assertOk()
            ->assertJson(['ok' => true, 'already' => true]);
        Mail::assertSent(ExamSubscriptionMail::class, 1);
    }

    public function test_unsubscribe_flow_by_token(): void
    {
        Mail::fake();

        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $res = $this->postJson('/api/subscriptions', [
            'email' => 'unsub@example.com',
            'directory_item_id' => $item->id,
        ])->assertCreated();

        $sub = ExamSubscription::findOrFail($res->json('subscription.id'));
        $token = $sub->unsubscribe_token;

        $this->getJson('/api/subscriptions/unsubscribe?token='.$token)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('subscription.email', 'unsub@example.com')
            ->assertJsonPath('subscription.status', 'active');

        $this->postJson('/api/subscriptions/unsubscribe', ['token' => $token])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('subscription.status', 'unsubscribed');
        $this->assertSame('unsubscribed', $sub->fresh()->status);

        // 已退订后再次查询仍可看到状态，且可重复退订（幂等）
        $this->postJson('/api/subscriptions/unsubscribe', ['token' => $token])->assertOk();
        $this->getJson('/api/subscriptions/unsubscribe?token='.$token)
            ->assertOk()
            ->assertJsonPath('subscription.status', 'unsubscribed');

        // 无效 token
        $this->getJson('/api/subscriptions/unsubscribe?token=not-a-real-token')->assertNotFound();
        $this->postJson('/api/subscriptions/unsubscribe', ['token' => 'not-a-real-token'])->assertNotFound();
    }

    public function test_notify_command_sends_reminder_once_and_skips_unsubscribed(): void
    {
        Mail::fake();

        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $start = now()->addDays(5)->toDateString();
        $item->update([
            'schedule' => array_merge(is_array($item->schedule) ? $item->schedule : [], [
                'exam_start' => $start,
            ]),
        ]);

        $active = ExamSubscription::create([
            'directory_item_id' => $item->id,
            'exam_id' => null,
            'email' => 'remind-active@example.com',
            'status' => 'active',
            'source' => 'landing',
        ]);
        $stopped = ExamSubscription::create([
            'directory_item_id' => $item->id,
            'exam_id' => null,
            'email' => 'remind-stopped@example.com',
            'status' => 'unsubscribed',
            'source' => 'landing',
        ]);

        $this->artisan('subscriptions:notify')->assertSuccessful();

        Mail::assertSent(ExamSubscriptionMail::class, 1);
        Mail::assertSent(ExamSubscriptionMail::class, function (ExamSubscriptionMail $mail) use ($start) {
            return $mail->hasTo('remind-active@example.com')
                && $mail->kind === 'reminder'
                && $mail->examStart === $start;
        });
        Mail::assertNotSent(ExamSubscriptionMail::class, fn (ExamSubscriptionMail $mail) => $mail->hasTo('remind-stopped@example.com'));

        $active->refresh();
        $this->assertNotNull($active->last_notified_at);
        $this->assertContains($start.':14', $active->notified_events ?? []);
        $this->assertNull($stopped->fresh()->last_notified_at);

        // 同一考试节点只提醒一次
        $this->artisan('subscriptions:notify')->assertSuccessful();
        Mail::assertSent(ExamSubscriptionMail::class, 1);
    }

    public function test_notify_command_dry_run_does_not_send_or_mark(): void
    {
        Mail::fake();

        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $start = now()->addDays(3)->toDateString();
        $item->update([
            'schedule' => array_merge(is_array($item->schedule) ? $item->schedule : [], [
                'exam_start' => $start,
            ]),
        ]);
        $sub = ExamSubscription::create([
            'directory_item_id' => $item->id,
            'exam_id' => null,
            'email' => 'dry-run@example.com',
            'status' => 'active',
            'source' => 'landing',
        ]);

        $this->artisan('subscriptions:notify', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] dry-run@example.com')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertNull($sub->fresh()->last_notified_at);
    }
}
