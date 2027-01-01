<?php

namespace App\Services\Ai;

class OutlineService
{
    public function __construct(private PromptBuilder $prompts) {}

    public function prompt(string $name, string $category, string $notes): string
    {
        return $this->prompts->outlinePrompt($name, $category, $notes);
    }

    public function generate(string $name, string $category, string $notes): array
    {
        $raw = AiClient::chat([
            ['role' => 'system', 'content' => PromptBuilder::SYSTEM],
            ['role' => 'user', 'content' => $this->prompt($name, $category, $notes)],
        ]);

        return $this->parse($raw);
    }

    public function import(string $text): array
    {
        return $this->parse($text);
    }

    private function parse(string $text): array
    {
        if (trim($text) === '') {
            throw new AiException('ai_bad_outline', '请先粘贴 AI 返回的考纲 JSON。');
        }
        $data = JsonUtil::decode($text);
        if (isset($data['exam']) && is_array($data['exam'])) {
            $data = $data['exam'];
        } elseif (isset($data['outline']) && is_array($data['outline'])) {
            $data = $data['outline'];
        }

        return $this->normalize($data);
    }

    public function normalize(array $d): array
    {
        $chaptersIn = $d['chapters'] ?? $d['syllabus'] ?? [];
        if (! is_array($chaptersIn) || count($chaptersIn) === 0) {
            throw new AiException('ai_bad_outline', '未解析到章节结构，请确认内容是考纲 JSON（需包含 chapters 数组）。');
        }

        $chapters = [];
        foreach ($chaptersIn as $ch) {
            if (is_string($ch)) {
                $ch = ['name' => $ch, 'kps' => []];
            }
            if (! is_array($ch)) {
                continue;
            }
            $chName = trim((string) ($ch['name'] ?? $ch['title'] ?? ''));
            if ($chName === '') {
                continue;
            }
            $kpsIn = $ch['kps'] ?? $ch['knowledge_points'] ?? $ch['points'] ?? [];
            $kps = [];
            foreach ((array) $kpsIn as $kp) {
                if (is_string($kp)) {
                    $kp = ['name' => $kp];
                }
                if (! is_array($kp)) {
                    continue;
                }
                $kpName = trim((string) ($kp['name'] ?? $kp['title'] ?? ''));
                if ($kpName === '') {
                    continue;
                }
                $imp = (int) ($kp['importance'] ?? 2);
                if ($imp < 1 || $imp > 3) {
                    $imp = 2;
                }
                $kps[] = [
                    'name' => mb_substr($kpName, 0, 80),
                    'summary' => mb_substr(trim((string) ($kp['summary'] ?? $kp['description'] ?? '')), 0, 200),
                    'importance' => $imp,
                ];
            }
            if (empty($kps)) {
                $kps[] = ['name' => $chName.' · 核心要点', 'summary' => '', 'importance' => 2];
            }
            $chapters[] = [
                'name' => mb_substr($chName, 0, 100),
                'description' => mb_substr(trim((string) ($ch['description'] ?? '')), 0, 300),
                'kps' => array_slice($kps, 0, 12),
            ];
            if (count($chapters) >= 30) {
                break;
            }
        }

        if (empty($chapters)) {
            throw new AiException('ai_bad_outline', '未解析到有效的章节与知识点，请检查 AI 返回的内容。');
        }

        $passRatio = (float) ($d['pass_ratio'] ?? 0.6);
        if ($passRatio > 1) {
            $passRatio = $passRatio / 100;
        }
        if ($passRatio <= 0 || $passRatio >= 1) {
            $passRatio = 0.6;
        }
        $duration = (int) ($d['duration_min'] ?? $d['duration'] ?? 120);
        if ($duration < 10 || $duration > 600) {
            $duration = 120;
        }

        return [
            'name' => mb_substr(trim((string) ($d['name'] ?? '未命名考试')), 0, 100),
            'category' => mb_substr(trim((string) ($d['category'] ?? '职业资格考试')) ?: '职业资格考试', 0, 40),
            'short_name' => mb_substr(trim((string) ($d['short_name'] ?? '')), 0, 20),
            'description' => mb_substr(trim((string) ($d['description'] ?? '')), 0, 500),
            'duration_min' => $duration,
            'pass_ratio' => round($passRatio, 2),
            'chapters' => $chapters,
        ];
    }
}
