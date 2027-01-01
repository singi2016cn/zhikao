<?php

namespace App\Filament\Support;

use App\Models\Chapter;
use App\Models\KnowledgePoint;

/**
 * 题目数据规整：后台表单与 JSON 导入共用。
 */
class QuestionPayload
{
    /**
     * 规整后台表单提交的题目数据。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFormData(array $data): array
    {
        $type = (string) ($data['type'] ?? 'single');

        $options = [];
        foreach ((array) ($data['options'] ?? []) as $opt) {
            if (! is_array($opt)) {
                continue;
            }
            $key = strtoupper(trim((string) ($opt['key'] ?? '')));
            $text = trim((string) ($opt['text'] ?? ''));
            if ($key === '' || $text === '') {
                continue;
            }
            $options[] = ['key' => $key, 'text' => $text];
        }

        if ($type === 'judge') {
            $options = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
        }

        if ($type === 'short') {
            $options = [];
        }

        $answer = array_values(array_filter(
            array_map(fn ($a) => strtoupper(trim((string) $a)), (array) ($data['answer'] ?? [])),
            fn ($a) => $a !== '',
        ));
        $validKeys = array_column($options, 'key');
        if ($validKeys !== []) {
            $answer = array_values(array_intersect($answer, $validKeys));
        }

        $answer = match ($type) {
            'single' => array_slice(array_values(array_unique($answer)), 0, 1),
            'multiple' => self::sortedUnique($answer),
            'judge' => [in_array($answer[0] ?? 'A', ['A', 'B'], true) ? $answer[0] : 'A'],
            default => [],
        };

        $data['options'] = $options === [] ? null : $options;
        $data['answer'] = $answer;
        $data['reference_answer'] = $type === 'short' ? trim((string) ($data['reference_answer'] ?? '')) : null;
        $data['explanation'] = filled($data['explanation'] ?? null) ? trim((string) $data['explanation']) : null;
        $data['difficulty'] = max(1, min(5, (int) ($data['difficulty'] ?? 2)));

        return $data;
    }

    /**
     * 把 JSON 里的一条题目规整为可入库的 Question 属性（含 kp_ids）。
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function fromImportItem(int $examId, ?int $chapterId, array $item): array
    {
        $stem = trim((string) ($item['stem'] ?? $item['question'] ?? $item['title'] ?? ''));
        if ($stem === '') {
            throw new \RuntimeException('缺少题干 stem');
        }

        $rawType = strtolower(trim((string) ($item['type'] ?? '')));
        $type = Options::TYPE_ALIASES[$rawType] ?? null;

        $options = self::normalizeImportOptions($item['options'] ?? $item['choices'] ?? []);

        $rawAnswer = $item['answer'] ?? $item['answers'] ?? $item['correctAnswer'] ?? $item['correct'] ?? null;

        if ($type === null) {
            $type = $rawAnswer !== null && is_string($rawAnswer) && $rawType === ''
                ? 'single'
                : ($rawType !== '' ? null : 'single');
        }
        if ($type === null) {
            throw new \RuntimeException("无法识别题型「{$rawType}」");
        }

        if ($type === 'judge') {
            $options = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
            $answer = [self::judgeKey($rawAnswer)];
        } elseif ($type === 'short') {
            $options = [];
            $answer = [];
        } else {
            if (count($options) < 2) {
                throw new \RuntimeException('选择题至少需要 2 个选项');
            }
            $validKeys = array_column($options, 'key');
            $picked = self::splitAnswer($rawAnswer);
            $picked = array_values(array_intersect(array_map('strtoupper', $picked), $validKeys));
            $picked = self::sortedUnique($picked);
            if ($picked === []) {
                throw new \RuntimeException('答案为空或与选项不匹配');
            }
            if (count($picked) === 1) {
                $type = 'single';
                $answer = $picked;
            } else {
                $type = 'multiple';
                $answer = $picked;
            }
        }

        $difficulty = max(1, min(5, (int) ($item['difficulty'] ?? 2)));
        $explanation = trim((string) ($item['explanation'] ?? $item['analysis'] ?? ''));
        $referenceAnswer = trim((string) ($item['reference_answer'] ?? $item['referenceAnswer'] ?? ''));

        $chapterId ??= self::resolveChapterId($examId, $item['chapter'] ?? null);
        $kpIds = self::resolveKpIds($examId, $item);

        return [
            'exam_id' => $examId,
            'chapter_id' => $chapterId,
            'type' => $type,
            'difficulty' => $difficulty,
            'stem' => $stem,
            'options' => $options === [] ? null : $options,
            'answer' => $answer,
            'explanation' => $explanation !== '' ? $explanation : null,
            'reference_answer' => $type === 'short' && $referenceAnswer !== '' ? $referenceAnswer : null,
            'source' => 'import',
            'kp_ids' => $kpIds,
        ];
    }

    /**
     * @return list<array{key: string, text: string}>
     */
    public static function normalizeImportOptions(mixed $raw): array
    {
        $options = [];

        if (! is_array($raw)) {
            return [];
        }

        if (array_is_list($raw)) {
            foreach ($raw as $index => $opt) {
                if (is_array($opt)) {
                    $key = strtoupper(trim((string) ($opt['key'] ?? $opt['label'] ?? self::letter($index))));
                    $text = trim((string) ($opt['text'] ?? $opt['content'] ?? $opt['value'] ?? ''));
                } else {
                    $key = self::letter($index);
                    $text = trim((string) $opt);
                }
                if ($text !== '') {
                    $options[] = ['key' => $key, 'text' => $text];
                }

                continue;
            }
        } else {
            foreach ($raw as $key => $text) {
                $key = strtoupper(trim((string) $key));
                $text = trim((string) (is_array($text) ? ($text['text'] ?? '') : $text));
                if ($key !== '' && $text !== '') {
                    $options[] = ['key' => $key, 'text' => $text];
                }
            }
        }

        // 去重键名
        $seen = [];
        $result = [];
        foreach ($options as $opt) {
            if (isset($seen[$opt['key']])) {
                continue;
            }
            $seen[$opt['key']] = true;
            $result[] = $opt;
        }

        return $result;
    }

    public static function judgeKey(mixed $raw): string
    {
        $value = $raw;
        if (is_array($value)) {
            $value = reset($value);
        }
        $v = strtolower(trim((string) $value));

        return match (true) {
            in_array($v, ['a', '1', 'true', 't', 'yes', 'y', '对', '正确', '√', '是'], true) => 'A',
            in_array($v, ['b', '0', 'false', 'f', 'no', 'n', '错', '错误', '×', '否'], true) => 'B',
            default => 'A',
        };
    }

    /**
     * @return list<string>
     */
    public static function splitAnswer(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw), fn ($v) => $v !== ''));
        }
        if ($raw === null) {
            return [];
        }
        $text = strtoupper(trim((string) $raw));
        if ($text === '') {
            return [];
        }
        if (str_contains($text, ',') || str_contains($text, '，') || str_contains($text, '、') || str_contains($text, ';')) {
            return array_values(array_filter(array_map('trim', preg_split('/[,，、;；\s]+/u', $text)), fn ($v) => $v !== ''));
        }

        // "ACD" 这类连写，或单个字母
        return str_split($text);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private static function sortedUnique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values);

        return $values;
    }

    private static function letter(int $index): string
    {
        return chr(65 + ($index % 26));
    }

    /**
     * 导入时按名称匹配知识点（支持 kp_names / knowledge_points / kps / kp_ids）。
     *
     * @param  array<string, mixed>  $item
     * @return list<int>
     */
    private static function resolveKpIds(int $examId, array $item): array
    {
        $raw = $item['kp_names'] ?? $item['knowledge_points'] ?? $item['kps'] ?? $item['kp'] ?? [];

        $names = [];
        if (is_string($raw)) {
            $names = array_values(array_filter(array_map('trim', preg_split('/[,，、;；]+/u', $raw))));
        } elseif (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_array($entry)) {
                    $name = trim((string) ($entry['name'] ?? ''));
                } else {
                    $name = trim((string) $entry);
                }
                if ($name !== '') {
                    $names[] = $name;
                }
            }
        }

        $ids = [];
        if ($names !== []) {
            $ids = KnowledgePoint::query()
                ->where('exam_id', $examId)
                ->whereIn('name', $names)
                ->pluck('id')
                ->all();
        }

        $explicit = $item['kp_ids'] ?? null;
        if (is_array($explicit) && $explicit !== []) {
            $valid = KnowledgePoint::query()
                ->where('exam_id', $examId)
                ->whereIn('id', array_map('intval', $explicit))
                ->pluck('id')
                ->all();
            $ids = array_merge($ids, $valid);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    private static function resolveChapterId(int $examId, mixed $chapterName): ?int
    {
        $name = trim((string) $chapterName);
        if ($name === '') {
            return null;
        }

        $id = Chapter::query()
            ->where('exam_id', $examId)
            ->where('name', $name)
            ->value('id');

        return $id ? (int) $id : null;
    }
}
