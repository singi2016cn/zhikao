<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Question;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 法律职业资格考试 · 章节与题库升级 Seeder（幂等）：
 * - 按法考客观题 15 个科目重写章节；
 * - 知识点由 23 个扩充至 57 个；
 * - 2027 题池保留原题并补充新题，2026 题池替换为全新题目，两年题池题目完全不重复。
 *
 * 单独执行：php artisan db:seed --class=LegalExamUpgradeSeeder --force
 * 之后请执行 CatalogSyllabusYearsSeeder 重新生成年份版本说明与展示卷。
 */
class LegalExamUpgradeSeeder extends Seeder
{
    public function run(): void
    {
        $exam = Exam::where('name', '法律职业资格考试')->first();
        if (! $exam) {
            return;
        }
        $data = require __DIR__.'/data/legal_exam_2027.php';

        DB::transaction(function () use ($exam, $data) {
            // 1. 重建章节
            $chapters = [];
            $pos = 0;
            foreach ($data['chapters'] as $name => $desc) {
                $chapter = Chapter::firstOrNew(['exam_id' => $exam->id, 'name' => $name]);
                $chapter->description = $desc;
                $chapter->position = $pos++;
                $chapter->save();
                $chapters[$name] = $chapter;
            }

            // 2. 既有知识点归位
            $kpPositions = [];
            foreach (KnowledgePoint::where('exam_id', $exam->id)->orderBy('id')->get() as $kp) {
                $chapterName = $data['existing_kp_map'][$kp->name] ?? null;
                if (! $chapterName || ! isset($chapters[$chapterName])) {
                    continue;
                }
                $pos = $kpPositions[$chapterName] ?? 0;
                $kpPositions[$chapterName] = $pos + 1;
                $kp->update(['chapter_id' => $chapters[$chapterName]->id, 'position' => $pos]);
            }

            // 3. 新增知识点
            foreach ($data['kps'] as [$name, $chapterName, $summary, $importance]) {
                $kp = KnowledgePoint::firstOrNew(['exam_id' => $exam->id, 'name' => $name]);
                $pos = $kpPositions[$chapterName] ?? 0;
                $kpPositions[$chapterName] = $pos + 1;
                $kp->chapter_id = $chapters[$chapterName]->id;
                $kp->summary = $summary;
                $kp->importance = $importance;
                $kp->position = $pos;
                $kp->save();
            }

            // 4. 删除旧章节
            Chapter::where('exam_id', $exam->id)->whereNotIn('name', array_keys($data['chapters']))->delete();

            // 校验每个章节均有知识点
            foreach ($chapters as $name => $chapter) {
                if (! KnowledgePoint::where('chapter_id', $chapter->id)->exists()) {
                    throw new \RuntimeException("LegalExamUpgradeSeeder: 章节没有知识点 [{$name}]");
                }
            }

            $kpByName = KnowledgePoint::where('exam_id', $exam->id)->get()->keyBy('name');
            $kpId = function (string $name) use ($kpByName): int {
                if (! $kpByName->has($name)) {
                    throw new \RuntimeException("LegalExamUpgradeSeeder: 未知知识点 [{$name}]");
                }

                return (int) $kpByName[$name]->id;
            };

            // 5. 旧题章节跟随知识点
            foreach (Question::where('exam_id', $exam->id)->with('knowledgePoints')->get() as $q) {
                $first = $q->knowledgePoints->first();
                if ($first && (int) $q->chapter_id !== (int) $first->chapter_id) {
                    $q->update(['chapter_id' => $first->chapter_id]);
                }
            }

            // 6. 2026 题池整体替换为全新题目（不与 2027 重复）
            foreach (Question::where('exam_id', $exam->id)->whereIn('year', [2026, 2025])->get() as $q) {
                $q->knowledgePoints()->detach();
                $q->delete();
            }

            $create = function (array $row, int $year) use ($exam, $kpId): void {
                [$kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
                if (Question::where('exam_id', $exam->id)->where('stem', $stem)->exists()) {
                    return;
                }
                $firstKp = $kpId($kpNames[0]);
                if ($type === 'judge') {
                    $options = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
                    $answer = in_array('对', $answer, true) ? ['A'] : ['B'];
                } else {
                    $options = collect($options)->values()->map(
                        fn ($text, $i) => ['key' => chr(65 + $i), 'text' => $text]
                    )->all();
                }
                $question = Question::create([
                    'exam_id' => $exam->id,
                    'chapter_id' => KnowledgePoint::find($firstKp)->chapter_id,
                    'type' => $type,
                    'difficulty' => $difficulty,
                    'stem' => $stem,
                    'options' => $options,
                    'answer' => $answer,
                    'explanation' => $explanation,
                    'source' => 'bank',
                    'year' => $year,
                    'uses' => 0,
                    'last_used_at' => null,
                ]);
                $question->knowledgePoints()->sync(array_map($kpId, $kpNames));
            };

            // 7. 2027 补充新题（原有 2027 题目保留）
            foreach ($data['questions_2027'] as $row) {
                $create($row, 2027);
            }

            // 8. 2026 全新题池
            foreach ($data['questions_2026'] as $row) {
                $create($row, 2026);
            }

            // 9. 统一判断题选项与答案格式（A 正确 / B 错误）
            foreach (Question::where('exam_id', $exam->id)->where('type', 'judge')->get() as $q) {
                $answer = $q->answer ?? [];
                if (in_array('对', $answer, true)) {
                    $answer = ['A'];
                } elseif (in_array('错', $answer, true)) {
                    $answer = ['B'];
                }
                $q->update([
                    'options' => [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']],
                    'answer' => $answer,
                ]);
            }

            // 10. 规范非判断题选项为 [{key,text}] 结构
            foreach (Question::where('exam_id', $exam->id)->where('type', '!=', 'judge')->get() as $q) {
                $options = $q->options ?? [];
                if ($options !== [] && ! is_array($options[0] ?? null)) {
                    $q->update([
                        'options' => collect($options)->values()->map(
                            fn ($text, $i) => ['key' => chr(65 + $i), 'text' => $text]
                        )->all(),
                    ]);
                }
            }

            // 11. 去重：同一年份内重复题干只保留一条
            foreach ([2027, 2026] as $year) {
                $seen = [];
                foreach (Question::where('exam_id', $exam->id)->where('year', $year)->orderBy('id')->get() as $q) {
                    if (isset($seen[$q->stem])) {
                        $q->knowledgePoints()->detach();
                        $q->delete();
                    } else {
                        $seen[$q->stem] = true;
                    }
                }
            }

            // 校验每个知识点至少有一道题
            foreach ($kpByName as $kp) {
                $has = Question::where('exam_id', $exam->id)
                    ->whereHas('knowledgePoints', fn ($q) => $q->where('knowledge_points.id', $kp->id))
                    ->exists();
                if (! $has) {
                    throw new \RuntimeException("LegalExamUpgradeSeeder: 知识点没有题目 [{$kp->name}]");
                }
            }
        });

        if ($this->command) {
            $this->command->info('法考章节与题库升级完成：15 章 / 57 知识点 / 2027 与 2026 题池均已去重。');
        }
    }
}
