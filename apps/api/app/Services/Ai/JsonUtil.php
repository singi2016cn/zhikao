<?php

namespace App\Services\Ai;

class JsonUtil
{
    /**
     * 从 AI 回复中稳健地提取 JSON（容忍代码块、前后说明文字、尾随逗号）。
     */
    public static function decode(string $text): array
    {
        $t = trim($text);
        $t = preg_replace('/^```(?:json|JSON)?\s*/u', '', $t) ?? $t;
        $t = preg_replace('/\s*```\s*$/u', '', $t) ?? $t;

        $data = json_decode($t, true);
        if (is_array($data)) {
            return $data;
        }

        // 截取第一个 { 或 [ 到最后一个 } 或 ]
        $candidates = [];
        $objStart = strpos($t, '{');
        if ($objStart !== false) {
            $objEnd = strrpos($t, '}');
            if ($objEnd !== false && $objEnd > $objStart) {
                $candidates[] = substr($t, $objStart, $objEnd - $objStart + 1);
            }
        }
        $arrStart = strpos($t, '[');
        if ($arrStart !== false) {
            $arrEnd = strrpos($t, ']');
            if ($arrEnd !== false && $arrEnd > $arrStart) {
                $candidates[] = substr($t, $arrStart, $arrEnd - $arrStart + 1);
            }
        }

        foreach ($candidates as $candidate) {
            $data = json_decode($candidate, true);
            if (! is_array($data)) {
                $fixed = preg_replace('/,\s*([}\]])/u', '$1', $candidate) ?? $candidate;
                $data = json_decode($fixed, true);
            }
            if (is_array($data)) {
                return $data;
            }
        }

        throw new AiException('ai_bad_json', 'AI 返回的内容不是有效的 JSON，请重试一次（或换一个更强的模型）。');
    }
}
