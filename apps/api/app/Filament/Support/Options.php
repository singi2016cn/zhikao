<?php

namespace App\Filament\Support;

use App\Services\Learning\PaperService;

class Options
{
    public const TYPES = [
        'single' => '单选题',
        'multiple' => '多选题',
        'judge' => '判断题',
        'short' => '简答题',
    ];

    public const TYPE_ALIASES = [
        'single' => 'single', '单选' => 'single', '单选题' => 'single', 'choice' => 'single', 'radio' => 'single',
        'multiple' => 'multiple', '多选' => 'multiple', '多选题' => 'multiple', 'multi' => 'multiple', 'checkbox' => 'multiple',
        'judge' => 'judge', '判断' => 'judge', '判断题' => 'judge', 'truefalse' => 'judge', 'tf' => 'judge', 'bool' => 'judge',
        'short' => 'short', '简答' => 'short', '简答题' => 'short', 'qa' => 'short', 'essay' => 'short', 'shortanswer' => 'short', '问答' => 'short', '问答题' => 'short', '案例题' => 'short',
    ];

    public const TYPE_COLORS = [
        'single' => 'primary',
        'multiple' => 'warning',
        'judge' => 'info',
        'short' => 'success',
    ];

    public const DIFFICULTIES = [
        1 => '基础',
        2 => '中等',
        3 => '较难',
        4 => '困难',
        5 => '挑战',
    ];

    public const SOURCES = [
        'builtin' => '内置题库',
        'manual' => '人工录入',
        'ai' => 'AI 生成',
        'import' => '导入',
    ];

    public const LEVELS = [
        'untouched' => '未学习',
        'weak' => '薄弱',
        'learning' => '巩固中',
        'familiar' => '熟悉',
        'mastered' => '已掌握',
    ];

    public const LEVEL_COLORS = [
        'untouched' => 'gray',
        'weak' => 'danger',
        'learning' => 'warning',
        'familiar' => 'info',
        'mastered' => 'success',
    ];

    public const ERROR_TYPES = [
        'concept' => '概念不清',
        'memory' => '记忆混淆',
        'careless' => '审题失误',
        'calc' => '计算失误',
        'blindspot' => '知识盲区',
        'method' => '方法不当',
    ];

    public const EXAM_CATEGORIES = [
        '职业资格考试' => '职业资格考试',
        '学历考试' => '学历考试',
        '语言考试' => '语言考试',
        '技能认证' => '技能认证',
        '学科课程' => '学科课程',
        '其他' => '其他',
    ];

    public const EXAM_COLORS = [
        'vermilion' => '朱砂',
        'jade' => '青绿',
        'amber' => '琥珀',
        'blue' => '石青',
        'rose' => '绛紫',
    ];

    public const PAPER_STATUSES = [
        'ready' => '待作答',
        'in_progress' => '作答中',
        'done' => '已完成',
    ];

    public const ATTEMPT_STATUSES = [
        'in_progress' => '作答中',
        'submitted' => '已交卷',
    ];

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return PaperService::KIND_LABELS;
    }

    /** @return array<int, string> */
    public static function importanceLevels(): array
    {
        return [1 => '低', 2 => '中', 3 => '高'];
    }

    public static function importanceColor(int $level): string
    {
        return match ($level) {
            3 => 'danger',
            2 => 'info',
            default => 'gray',
        };
    }

    public static function label(array $map, mixed $value, ?string $fallback = null): string
    {
        return $map[$value] ?? $fallback ?? (string) $value;
    }
}
