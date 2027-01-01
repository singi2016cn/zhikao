<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Support\AiUsage;
use Illuminate\Support\Facades\Http;
use Throwable;

class AiClient
{
    public const PRESETS = [
        ['id' => 'deepseek', 'name' => 'DeepSeek', 'base_url' => 'https://api.deepseek.com/v1', 'model' => 'deepseek-chat'],
        ['id' => 'qwen', 'name' => '通义千问', 'base_url' => 'https://dashscope.aliyuncs.com/compatible-mode/v1', 'model' => 'qwen-plus'],
        ['id' => 'openai', 'name' => 'OpenAI', 'base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-4o-mini'],
        ['id' => 'siliconflow', 'name' => '硅基流动', 'base_url' => 'https://api.siliconflow.cn/v1', 'model' => 'deepseek-ai/DeepSeek-V3'],
        ['id' => 'zhipu', 'name' => '智谱 AI', 'base_url' => 'https://open.bigmodel.cn/api/paas/v4', 'model' => 'glm-4-plus'],
        ['id' => 'custom', 'name' => '自定义（OpenAI 兼容）', 'base_url' => '', 'model' => ''],
    ];

    /**
     * 读取 AI 配置：数据库「设置」优先，其次 .env。
     */
    public static function config(): array
    {
        $saved = Setting::getValue('ai', []);

        return [
            'provider' => $saved['provider'] ?? env('AI_PROVIDER', 'deepseek'),
            'base_url' => rtrim((string) ($saved['base_url'] ?? env('AI_BASE_URL', 'https://api.deepseek.com/v1')), '/'),
            'api_key' => (string) ($saved['api_key'] ?? env('AI_API_KEY', '')),
            'model' => (string) ($saved['model'] ?? env('AI_MODEL', 'deepseek-chat')),
            'temperature' => (float) ($saved['temperature'] ?? env('AI_TEMPERATURE', 0.6)),
            'from_settings' => ! empty($saved),
        ];
    }

    public static function isConfigured(?array $cfg = null): bool
    {
        $cfg ??= self::config();

        return trim((string) $cfg['api_key']) !== '' && trim((string) $cfg['base_url']) !== '' && trim((string) $cfg['model']) !== '';
    }

    public static function maskedKey(?array $cfg = null): string
    {
        $cfg ??= self::config();
        $key = (string) $cfg['api_key'];
        if ($key === '') {
            return '';
        }

        return strlen($key) <= 8 ? str_repeat('•', strlen($key)) : substr($key, 0, 3).'••••••'.substr($key, -4);
    }

    public static function chat(array $messages, ?float $temperature = null, ?array $cfg = null): string
    {
        $cfg ??= self::config();
        if (! self::isConfigured($cfg)) {
            throw new AiException('ai_not_configured', '尚未配置 AI 模型服务，请先在「设置 → AI 模型」中填写 API Key。');
        }

        $url = rtrim((string) $cfg['base_url'], '/').'/chat/completions';

        try {
            $response = Http::withToken((string) $cfg['api_key'])
                ->acceptJson()
                ->timeout(180)
                ->connectTimeout(15)
                ->post($url, [
                    'model' => $cfg['model'],
                    'messages' => $messages,
                    'temperature' => $temperature ?? $cfg['temperature'],
                    'stream' => false,
                ]);
        } catch (Throwable $e) {
            AiUsage::record(false);
            $host = parse_url($url, PHP_URL_HOST) ?: $url;
            throw new AiException('ai_network', "无法连接 AI 服务（{$host}），请检查 Base URL、网络或代理后重试。");
        }

        if ($response->failed()) {
            AiUsage::record(false);
            $status = $response->status();
            $detail = $response->json('error.message') ?? $response->json('message') ?? '';
            $detail = is_string($detail) ? mb_substr($detail, 0, 160) : '';
            $message = match (true) {
                $status === 401 => 'API Key 无效或已过期（401）。',
                $status === 402 => 'AI 账户额度不足（402）。',
                $status === 403 => 'AI 服务拒绝访问（403）'.($detail !== '' ? '：'.$detail : '，请检查 Key 的权限。'),
                $status === 404 => '接口地址或模型不存在（404），请检查 Base URL 与模型名称。',
                $status === 429 => 'AI 请求过于频繁或额度受限（429），请稍后再试。',
                $status >= 500 => "AI 服务暂时不可用（{$status}），请稍后再试。",
                default => 'AI 请求失败（'.$status.'）'.($detail !== '' ? '：'.$detail : '，请检查模型配置。'),
            };
            throw new AiException('ai_http_'.$status, $message, $status);
        }

        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            AiUsage::record(false);
            throw new AiException('ai_empty', 'AI 返回了空内容，请重试或更换模型。');
        }

        AiUsage::record(true);

        return $content;
    }

    /**
     * 测试连接（可直接传入表单值做未保存测试）。
     */
    public static function test(array $override = []): array
    {
        $cfg = self::config();
        foreach (['provider', 'base_url', 'model'] as $field) {
            if (! empty($override[$field])) {
                $cfg[$field] = $override[$field];
            }
        }
        if (! empty($override['api_key'])) {
            $cfg['api_key'] = $override['api_key'];
        }
        if (isset($override['temperature']) && $override['temperature'] !== '') {
            $cfg['temperature'] = (float) $override['temperature'];
        }
        $cfg['base_url'] = rtrim((string) $cfg['base_url'], '/');

        if (! self::isConfigured($cfg)) {
            throw new AiException('ai_not_configured', '请先填写 Base URL、模型与 API Key。');
        }

        $started = microtime(true);
        $reply = self::chat([
            ['role' => 'system', 'content' => 'You are a connectivity probe. Reply with the single word: pong'],
            ['role' => 'user', 'content' => 'ping'],
        ], 0, $cfg);

        return [
            'ok' => true,
            'latency_ms' => (int) round((microtime(true) - $started) * 1000),
            'reply' => mb_substr(trim($reply), 0, 40),
            'model' => $cfg['model'],
        ];
    }
}
