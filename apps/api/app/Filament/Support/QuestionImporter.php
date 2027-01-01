<?php

namespace App\Filament\Support;

use App\Models\Exam;
use App\Models\Question;
use Illuminate\Support\Facades\DB;
use Throwable;

class QuestionImporter
{
    /**
     * 批量导入题目 JSON。
     *
     * @return array{imported: int, total: int, errors: list<string>}
     */
    public static function import(Exam $exam, ?int $chapterId, string $payload): array
    {
        $payload = trim($payload);
        if ($payload === '') {
            throw new \RuntimeException('请粘贴题目 JSON。');
        }

        $data = json_decode($payload, true);
        if (! is_array($data)) {
            throw new \RuntimeException('JSON 解析失败：'.json_last_error_msg());
        }

        if (isset($data['questions']) && is_array($data['questions'])) {
            $items = $data['questions'];
        } elseif (array_is_list($data)) {
            $items = $data;
        } elseif (isset($data['stem'])) {
            $items = [$data];
        } else {
            throw new \RuntimeException('未找到题目数组：请传入题目数组，或 {"questions": [...]}。');
        }

        $imported = 0;
        $errors = [];

        foreach ($items as $i => $item) {
            $no = $i + 1;
            try {
                if (! is_array($item)) {
                    throw new \RuntimeException('题目不是 JSON 对象');
                }
                $q = QuestionPayload::fromImportItem($exam->id, $chapterId, $item);
                $kpIds = $q['kp_ids'];
                unset($q['kp_ids']);

                DB::transaction(function () use ($q, $kpIds, &$imported) {
                    $question = Question::create($q);
                    if ($kpIds !== []) {
                        $question->knowledgePoints()->sync($kpIds);
                    }
                    $imported++;
                });
            } catch (Throwable $e) {
                $errors[] = "第 {$no} 题：".$e->getMessage();
            }
        }

        return ['imported' => $imported, 'errors' => $errors, 'total' => count($items)];
    }
}
