<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 中级会计 / 高级会计 / 注册会计师 · 2027 年度大纲升级 Seeder（幂等、非破坏性）：
 * - 依据各考试最新官方大纲（高级为财政部 2026-12-28 发布的 2027 正式大纲；中级/CPA 为 2026 年度最新大纲 + 现行有效法规口径，
 *   2027 大纲尚未发布，待官方发布后校准）；
 * - 可重复执行，不删除任何已有题目或作答记录；保留原 6 章与原有知识点/题目关联，按大纲重命名部分章节、重写章节说明与讲义，
 *   新增官方新增考点对应的知识点（新增 KP 均配套题目）；
 * - 补齐 2026 / 2025 往年题池至标准卷题量结构（22 单 / 4 多 / 4 判），使各年份官方展示卷 100% 取自当年题库；
 * - 原位更新 6 张官方展示卷（标题与基础数据文件 hot_papers 严格一致）。
 *
 * 单独执行：php artisan db:seed --class=Accounting2027UpgradeSeeder --force
 */
class Accounting2027UpgradeSeeder extends Seeder
{
    private const FILES = [
        'accounting_intermediate_2027.php',
        'accounting_senior_2027.php',
        'cpa_2027.php',
    ];

    public function run(): void
    {
        foreach (self::FILES as $file) {
            $data = require __DIR__.'/data/'.$file;
            $exam = Exam::where('name', $data['exam_name'])->first();
            if (! $exam) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 考试不存在 [{$data['exam_name']}]，请先运行 CatalogExamSeeder");
            }

            $base = require __DIR__.'/data/exams/'.$data['base_file'];

            DB::transaction(function () use ($exam, $data, $base, $file) {
                $renames = $data['chapter_renames'] ?? [];
                $this->renameChapters($exam, $renames);
                $this->upsertChaptersAndKps($exam, $data['chapter_descriptions'] ?? [], $data['new_kps'] ?? []);
                $this->upsertExamMetaAndEditions($exam, $data, $renames);
                $inserted = $this->seedQuestions($exam, $data['questions'] ?? []);
                $this->syncShowcasePapers($exam, $base['hot_papers'], $data['syllabus_tag'] ?? '2027-official');

                if ($this->command) {
                    $this->command->info("{$data['exam_name']} 2027 升级完成（{$file}）：新增题目 {$inserted} 题，题库共 "
                        .Question::where('exam_id', $exam->id)->count().' 题。');
                }
            });

            app(OwnerContext::class)->reset();
        }
    }

    private function renameChapters(Exam $exam, array $renames): void
    {
        if (empty($renames)) {
            return;
        }

        $chapters = $exam->chapters()->get()->keyBy('name');
        foreach ($renames as $old => $new) {
            $chapter = $chapters->get($old);
            if (! $chapter) {
                continue; // 已重命名过（幂等）或不存在
            }
            if ($chapters->has($new)) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 章节重命名目标已存在 [{$new}]");
            }
            $chapter->update(['name' => $new]);
            $chapters->forget($old);
            $chapters->put($new, $chapter);
        }
    }

    private function upsertChaptersAndKps(Exam $exam, array $descriptions, array $newKps): void
    {
        $chapters = $exam->chapters()->get()->keyBy('name');

        foreach ($descriptions as $chapterName => $desc) {
            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 章节不存在 [{$chapterName}]（更新说明）");
            }
            $chapter->update(['description' => $desc]);
        }

        foreach ($newKps as $chapterName => $rows) {
            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 章节不存在 [{$chapterName}]（新增知识点）");
            }
            $kpPos = $chapter->kps()->max('position') ?? -1;
            foreach ($rows as $row) {
                [$kpName, $summary, $importance] = $row;
                $kp = $chapter->kps()->where('name', $kpName)->first();
                if ($kp) {
                    $kp->update(['summary' => $summary, 'importance' => $importance]);
                } else {
                    $chapter->kps()->create([
                        'exam_id' => $exam->id,
                        'name' => $kpName,
                        'summary' => $summary,
                        'importance' => $importance,
                        'position' => ++$kpPos,
                    ]);
                }
            }
        }
    }

    private function upsertExamMetaAndEditions(Exam $exam, array $data, array $renames): void
    {
        $spec = $data['edition_2027'];
        $exam->load('chapters.kps');

        $kpNotes2027 = $spec['kp_notes_extra'] ?? [];
        foreach ($exam->chapters as $chapter) {
            foreach ($chapter->kps as $kp) {
                if (! isset($kpNotes2027[$kp->name])) {
                    $kpNotes2027[$kp->name] = "【2027 版教材讲义】{$kp->summary}";
                }
            }
        }

        $edition2027 = [
            'year' => 2027,
            'label' => $spec['label'],
            'note' => $spec['note'],
            'changes' => $spec['changes'],
            'chapter_notes' => $spec['chapter_notes'],
            'kp_notes' => $kpNotes2027,
        ];

        $editions = collect($exam->syllabus_editions ?? [])->keyBy('year');
        // 章节重命名后同步往年版本 chapter_notes 的键，保证年份切换仍能命中章节说明
        if (! empty($renames)) {
            foreach ($editions as $year => $edition) {
                if (! is_array($edition) || empty($edition['chapter_notes'])) {
                    continue;
                }
                $notes = $edition['chapter_notes'];
                foreach ($renames as $old => $new) {
                    if (array_key_exists($old, $notes) && ! array_key_exists($new, $notes)) {
                        $notes[$new] = $notes[$old];
                        unset($notes[$old]);
                    }
                }
                $edition['chapter_notes'] = $notes;
                $editions->put($year, $edition);
            }
        }

        // 2026 与 2025 版次保留并补充新增知识点的往年对照说明
        foreach ([2026, 2025] as $pastYear) {
            $past = $editions->get($pastYear);
            if (is_array($past)) {
                $past['kp_notes'] = array_merge($past['kp_notes'] ?? [], $spec['past_kp_notes'] ?? []);
                $editions->put($pastYear, $past);
            }
        }
        $editions->put(2027, $edition2027);
        $sortedEditions = $editions->values()->sortByDesc('year')->values()->all();

        $exam->update([
            'description' => $data['description'] ?? $exam->description,
            'syllabus_editions' => $sortedEditions,
        ]);
    }

    private function seedQuestions(Exam $exam, array $rows): int
    {
        $chapters = $exam->chapters()->with('kps')->get()->keyBy('name');
        $existingStems = Question::where('exam_id', $exam->id)->pluck('stem')->flip()->all();
        $inserted = 0;

        foreach ($rows as $i => $row) {
            [$chapterName, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
            $year = isset($row[8]) ? (int) $row[8] : 2027;
            if (isset($existingStems[$stem])) {
                continue;
            }

            $chapter = $chapters->get($chapterName);
            if (! $chapter) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 章节不存在 [{$chapterName}]（第 ".($i + 1).' 题）');
            }

            $kpIds = [];
            foreach ($kpNames as $kpName) {
                $kp = $chapter->kps->firstWhere('name', $kpName);
                if (! $kp) {
                    throw new \RuntimeException("Accounting2027UpgradeSeeder: 知识点不存在 [{$chapterName} / {$kpName}]（第 ".($i + 1).' 题）');
                }
                $kpIds[] = $kp->id;
            }

            if ($type === 'judge') {
                $opts = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
            } else {
                if (! is_array($options) || count($options) < 3) {
                    throw new \RuntimeException("Accounting2027UpgradeSeeder: 选项不足（第 ".($i + 1)." 题 {$stem}）");
                }
                $opts = [];
                foreach (array_values($options) as $j => $text) {
                    $opts[] = ['key' => chr(65 + $j), 'text' => $text];
                }
            }

            $keys = array_column($opts, 'key');
            $answer = array_values($answer);
            sort($answer);
            if ($answer === [] || array_diff($answer, $keys)) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 答案不在选项内（第 ".($i + 1)." 题 {$stem}）");
            }
            if ($type === 'single' && count($answer) !== 1) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 单选题答案不唯一（第 ".($i + 1)." 题 {$stem}）");
            }
            if ($type === 'multiple' && count($answer) < 2) {
                throw new \RuntimeException("Accounting2027UpgradeSeeder: 多选题答案少于 2 个（第 ".($i + 1)." 题 {$stem}）");
            }

            $q = Question::create([
                'exam_id' => $exam->id,
                'chapter_id' => $chapter->id,
                'type' => $type,
                'difficulty' => $difficulty,
                'stem' => $stem,
                'options' => $opts,
                'answer' => $answer,
                'explanation' => $explanation,
                'source' => 'builtin',
                'year' => $year,
            ]);
            $q->knowledgePoints()->sync($kpIds);
            $existingStems[$stem] = true;
            $inserted++;
        }

        return $inserted;
    }

    private function syncShowcasePapers(Exam $exam, array $hotSpecs, string $syllabusTag): void
    {
        app(OwnerContext::class)->reset();
        $papersService = app(PaperService::class);
        $keptIds = [];

        foreach ($hotSpecs as $spec) {
            $kind = $spec['kind'];
            $year = (int) $spec['year'];
            $counts = $papersService->defaultCounts($kind);
            $picked = $papersService->pickFromBank($exam, $counts, ['difficulty' => 'balanced', 'year' => $year]);
            if ($picked->isEmpty()) {
                continue;
            }
            $ordered = $papersService->orderQuestions($exam, $picked, $counts);
            $meta = [
                'source' => 'bank',
                'requested_counts' => $counts,
                'showcase' => true,
                'year' => $year,
            ];
            if ($year === 2027) {
                $meta['syllabus'] = $syllabusTag;
            }

            $total = 0.0;
            foreach ($ordered as $q) {
                $total += (float) (PaperService::SCORE_RULE[$q->type] ?? 2);
            }
            $total = round($total, 1);

            // 优先原位更新同 kind + year 的公开展示卷，保持试卷 ID 与历史链接稳定
            $paper = Paper::where('exam_id', $exam->id)
                ->whereNull('user_id')
                ->whereNull('guest_id')
                ->where('kind', $kind)
                ->where('year', $year)
                ->get()
                ->first(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));

            if ($paper) {
                $paper->update([
                    'title' => $spec['title'],
                    'question_ids' => $ordered->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'duration_min' => $spec['minutes'] ?? $papersService->defaultDuration($kind),
                    'total_score' => $total,
                    'pass_score' => round($total * (float) $exam->pass_ratio, 1),
                    'score_rule' => PaperService::SCORE_RULE,
                    'status' => 'ready',
                    'meta' => $meta,
                    'user_id' => null,
                    'guest_id' => null,
                ]);
            } else {
                $paper = $papersService->createPaper($exam, $kind, $ordered, $spec['title'], $spec['minutes'] ?? null, $meta);
            }

            $keptIds[] = $paper->id;
        }

        // 清理多余的旧公开展示卷（仅删除无作答记录的展示卷，保护真实作答历史）
        Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false) && ! in_array($p->id, $keptIds, true))
            ->each(function (Paper $p) {
                if ($p->attempts()->count() === 0) {
                    $p->delete();
                }
            });
    }
}
