<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Support\AiUsage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 管理类 API 鉴权、AI 用量统计与 AI 消耗接口限流测试。
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=AdminApiGuardTest
 */
class AdminApiGuardTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $normal;

    private string $adminToken;

    private string $normalToken;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('users')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }

        $this->admin = User::create([
            'name' => '接口管理员',
            'email' => 'api-admin-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        $this->normal = User::create([
            'name' => '接口普通用户',
            'email' => 'api-user-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => false,
        ]);

        $this->adminToken = $this->admin->createToken('test')->plainTextToken;
        $this->normalToken = $this->normal->createToken('test')->plainTextToken;
    }

    private function auth(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    public function test_admin_endpoints_reject_guests_and_normal_users(): void
    {
        $before = Setting::getValue('ai');

        $endpoints = [
            ['PUT', '/api/settings/ai', ['provider' => 'custom', 'base_url' => 'https://evil.example/v1', 'model' => 'x', 'api_key' => 'sk-evil']],
            ['POST', '/api/settings/ai/test', ['base_url' => 'https://evil.example/v1', 'model' => 'x', 'api_key' => 'sk-evil']],
            ['POST', '/api/ai/outline', ['mode' => 'prompt', 'exam_name' => '测试考试']],
            ['GET', '/api/export', []],
        ];

        foreach ($endpoints as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload)->assertStatus(401);
            $this->json($method, $uri, $payload, $this->auth($this->normalToken))->assertStatus(403);
        }

        // 普通用户尝试改写 AI 配置后，配置必须保持不变
        $this->assertSame($before, Setting::getValue('ai'));
    }

    public function test_admin_can_use_admin_endpoints(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200),
        ]);

        $this->json('PUT', '/api/settings/ai', [
            'provider' => 'custom',
            'base_url' => 'https://api.example.test/v1',
            'model' => 'test-model',
            'api_key' => 'sk-test-key',
        ], $this->auth($this->adminToken))
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('model', 'test-model');

        $this->json('POST', '/api/settings/ai/test', [], $this->auth($this->adminToken))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->json('POST', '/api/ai/outline', [
            'mode' => 'prompt',
            'exam_name' => '测试考试',
        ], $this->auth($this->adminToken))
            ->assertOk()
            ->assertJsonStructure(['prompt', 'system']);

        $export = $this->get('/api/export', $this->auth($this->adminToken));
        $export->assertOk();
        $this->assertStringContainsString('attachment', (string) $export->headers->get('Content-Disposition'));
    }

    public function test_ai_usage_is_recorded_on_success_and_failure(): void
    {
        Setting::setValue('ai', [
            'provider' => 'custom',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test-key',
            'model' => 'test-model',
            'temperature' => 0.5,
        ]);
        Setting::query()->where('key', 'ai_usage')->delete();

        Http::fake([
            '*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'ok']]]], 200)
                ->push(['error' => ['message' => 'boom']], 500),
        ]);

        $this->assertSame('ok', AiClient::chat([['role' => 'user', 'content' => 'hi']]));
        $summary = AiUsage::summary();
        $this->assertSame(1, $summary['today_calls']);
        $this->assertSame(0, $summary['today_failures']);

        try {
            AiClient::chat([['role' => 'user', 'content' => 'hi again']]);
            $this->fail('AI 返回 500 时应抛出 AiException');
        } catch (AiException) {
            // 预期
        }

        $summary = AiUsage::summary();
        $this->assertSame(2, $summary['today_calls']);
        $this->assertSame(1, $summary['today_failures']);
        $this->assertSame(2, $summary['calls']);
        $this->assertSame(1, $summary['failures']);
    }

    public function test_ai_endpoint_is_rate_limited(): void
    {
        $payload = ['mode' => 'prompt', 'exam_name' => '限流测试考试'];

        for ($i = 0; $i < 20; $i++) {
            $this->json('POST', '/api/ai/outline', $payload, $this->auth($this->adminToken))->assertOk();
        }

        $this->json('POST', '/api/ai/outline', $payload, $this->auth($this->adminToken))->assertStatus(429);
    }
}
