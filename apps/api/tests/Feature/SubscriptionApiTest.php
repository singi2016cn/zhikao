<?php

namespace Tests\Feature;

use App\Filament\Resources\DirectoryItems\Pages\EditDirectoryItem;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\ExamSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 考试分类介绍、最近一场考试信息与邮箱订阅测试（事务回滚）：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=SubscriptionApiTest
 */
class SubscriptionApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('exam_subscriptions') || ! Schema::hasColumn('directory_items', 'intro')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试。');
        }
    }

    public function test_directory_payload_contains_intro_and_latest_exam_for_all_items(): void
    {
        $res = $this->getJson('/api/directory')->assertOk();
        $items = collect($res->json('directory.tracks'))
            ->flatMap(fn ($track) => collect($track['types'])->flatMap(fn ($type) => $type['items']));

        $this->assertCount(73, $items);

        foreach ($items as $item) {
            $name = $item['name'];
            $this->assertNotEmpty($item['intro']['tagline'] ?? null, "{$name} 缺少一句话定位");
            $this->assertNotEmpty($item['intro']['summary'] ?? null, "{$name} 缺少考试介绍");
            $this->assertNotEmpty($item['intro']['facts'] ?? [], "{$name} 缺少考试要点");
            $this->assertNotEmpty($item['intro']['tips'] ?? [], "{$name} 缺少报名/备考提示");
            $this->assertSame(2027, $item['schedule']['year'] ?? null, "{$name} 缺少最近考试年度");
            $this->assertNotEmpty($item['schedule']['title'] ?? null, "{$name} 缺少最近考试名称");
            $this->assertNotEmpty($item['schedule']['source'] ?? null, "{$name} 缺少信息来源");
        }

        // 首页与目录接口同源，会计分类应包含 2027 年已公布的报名与考试时间
        $home = $this->getJson('/api/home')->assertOk();
        $accounting = collect($home->json('directory.tracks'))
            ->flatMap(fn ($track) => collect($track['types'])->flatMap(fn ($type) => $type['items']))
            ->first(fn ($item) => $item['track'] === 'tech' && $item['seq'] === 38);
        $this->assertNotNull($accounting);
        $this->assertStringContainsString('2027-01-05', $accounting['schedule']['registration']);
        $this->assertStringContainsString('2027-05-15', $accounting['schedule']['exam_date']);
        $this->assertSame('2027-05-15', $accounting['schedule']['exam_start']);
    }

    public function test_guest_can_subscribe_and_repeat_submit_is_idempotent(): void
    {
        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $exam = Exam::where('directory_item_id', $item->id)->orderBy('id')->firstOrFail();

        $payload = [
            'email' => 'Test.User@Example.com',
            'directory_item_id' => $item->id,
            'exam_id' => $exam->id,
            'source' => 'landing',
        ];

        $first = $this->postJson('/api/subscriptions', $payload)
            ->assertCreated()
            ->assertJson(['ok' => true, 'already' => false]);
        $this->assertSame('test.user@example.com', $first->json('subscription.email'));
        $this->assertSame('active', $first->json('subscription.status'));

        $sub = ExamSubscription::where('email', 'test.user@example.com')->firstOrFail();
        $this->assertSame($item->id, $sub->directory_item_id);
        $this->assertSame($exam->id, $sub->exam_id);

        $second = $this->postJson('/api/subscriptions', $payload)
            ->assertOk()
            ->assertJson(['ok' => true, 'already' => true]);
        $this->assertSame($first->json('subscription.id'), $second->json('subscription.id'));
        $this->assertSame(1, ExamSubscription::where('email', 'test.user@example.com')->count());
    }

    public function test_subscription_for_category_without_specific_exam(): void
    {
        $item = DirectoryItem::where('track', 'tech')->where('seq', 1)->firstOrFail();

        $res = $this->postJson('/api/subscriptions', [
            'email' => 'category@example.com',
            'directory_item_id' => $item->id,
        ])->assertCreated()->assertJson(['ok' => true, 'already' => false]);

        $this->assertNull($res->json('subscription.exam_id'));
        $this->assertDatabaseHas('exam_subscriptions', [
            'directory_item_id' => $item->id,
            'exam_id' => null,
            'email' => 'category@example.com',
            'status' => 'active',
        ]);
    }

    public function test_subscription_validation_rules(): void
    {
        $accounting = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        $cpaExam = Exam::where('name', '注册会计师')->firstOrFail();

        $this->postJson('/api/subscriptions', ['email' => 'not-an-email', 'directory_item_id' => $accounting->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/subscriptions', ['email' => 'ok@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('directory_item_id');

        $this->postJson('/api/subscriptions', ['email' => 'ok@example.com', 'directory_item_id' => 999999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('directory_item_id');

        // 考试不属于所选分类时拒绝
        $this->postJson('/api/subscriptions', [
            'email' => 'ok@example.com',
            'directory_item_id' => $accounting->id,
            'exam_id' => $cpaExam->id,
        ])->assertStatus(422)->assertJsonValidationErrors('exam_id');

        $this->assertSame(0, ExamSubscription::where('email', 'ok@example.com')->count());
    }

    public function test_admin_can_view_subscriptions_and_edit_directory_intro(): void
    {
        $item = DirectoryItem::where('track', 'tech')->where('seq', 38)->firstOrFail();
        ExamSubscription::create([
            'directory_item_id' => $item->id,
            'exam_id' => null,
            'email' => 'admin-view@example.com',
            'status' => 'active',
            'source' => 'landing',
        ]);

        $admin = User::where('is_admin', true)->firstOrFail();
        $this->actingAs($admin)->get('/admin/subscriptions')->assertOk()->assertSee('admin-view@example.com');
        $this->actingAs($admin)->get('/admin/directory-items')->assertOk();

        // 后台可编辑考试介绍与最近一场考试信息
        Livewire::test(EditDirectoryItem::class, ['record' => $item->getKey()])
            ->fillForm([
                'intro.tagline' => '测试定位：会计职称考试',
                'intro.summary' => '测试介绍段落',
                'intro.facts' => ['报考条件' => '高中及以上学历'],
                'intro.tips' => ['测试提示一'],
                'schedule.title' => '2027 年度全国会计专业技术资格考试',
                'schedule.registration' => '2027-01-05 至 2027-01-27',
                'schedule.exam_date' => '2027-05-15 至 05-17',
                'schedule.exam_start' => '2027-05-15',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $item->fresh();
        $this->assertSame('测试定位：会计职称考试', $fresh->intro['tagline']);
        $this->assertSame('高中及以上学历', $fresh->intro['facts']['报考条件']);
        $this->assertSame(['测试提示一'], $fresh->intro['tips']);
        $this->assertSame('2027-05-15', $fresh->schedule['exam_start']);
    }
}
