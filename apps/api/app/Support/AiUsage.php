<?php

namespace App\Support;

use App\Models\Setting;

/**
 * AI 调用量统计：按天记录在 settings.key='ai_usage'，保留最近 30 天。
 * 只统计次数与失败次数，不保存提示词或模型返回内容。
 */
class AiUsage
{
    public const KEEP_DAYS = 30;

    public static function record(bool $ok = true): void
    {
        $all = Setting::getValue('ai_usage', []);
        if (! is_array($all)) {
            $all = [];
        }

        $today = now()->format('Y-m-d');
        $row = $all[$today] ?? ['calls' => 0, 'failures' => 0];
        $row['calls'] = (int) ($row['calls'] ?? 0) + 1;
        if (! $ok) {
            $row['failures'] = (int) ($row['failures'] ?? 0) + 1;
        }
        $all[$today] = $row;

        $cutoff = now()->subDays(self::KEEP_DAYS)->format('Y-m-d');
        foreach (array_keys($all) as $date) {
            if ($date < $cutoff) {
                unset($all[$date]);
            }
        }

        Setting::setValue('ai_usage', $all);
    }

    /**
     * @return array{today_calls: int, today_failures: int, calls: int, failures: int, days: int}
     */
    public static function summary(): array
    {
        $all = Setting::getValue('ai_usage', []);
        if (! is_array($all)) {
            $all = [];
        }

        $today = now()->format('Y-m-d');
        $todayRow = $all[$today] ?? ['calls' => 0, 'failures' => 0];
        $calls = 0;
        $failures = 0;
        foreach ($all as $row) {
            $calls += (int) ($row['calls'] ?? 0);
            $failures += (int) ($row['failures'] ?? 0);
        }

        return [
            'today_calls' => (int) ($todayRow['calls'] ?? 0),
            'today_failures' => (int) ($todayRow['failures'] ?? 0),
            'calls' => $calls,
            'failures' => $failures,
            'days' => count($all),
        ];
    }
}
