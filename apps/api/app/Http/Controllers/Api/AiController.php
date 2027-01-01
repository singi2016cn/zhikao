<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Ai\OutlineService;
use App\Services\Ai\PromptBuilder;
use Illuminate\Http\Request;

class AiController extends Controller
{
    /**
     * 生成考试大纲：直接调用 / 返回提示词 / 解析粘贴文本。
     */
    public function outline(Request $request, OutlineService $outline)
    {
        $data = $request->validate([
            'mode' => 'required|in:direct,prompt,import',
            'exam_name' => 'required|string|max:120',
            'category' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:6000',
            'text' => 'nullable|string',
        ]);

        $name = trim($data['exam_name']);
        $category = trim((string) ($data['category'] ?? '')) ?: '职业资格考试';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($data['mode'] === 'prompt') {
            return ['prompt' => $outline->prompt($name, $category, $notes), 'system' => PromptBuilder::SYSTEM];
        }
        if ($data['mode'] === 'import') {
            return ['outline' => $outline->import((string) ($data['text'] ?? ''))];
        }
        if (! AiClient::isConfigured()) {
            throw new AiException('ai_not_configured', '尚未配置 AI 模型服务，请先到「设置 → AI 模型」填写，或使用「复制提示词」模式。');
        }

        return ['outline' => $outline->generate($name, $category, $notes)];
    }
}
