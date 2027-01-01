<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 职业资格考试 · 年份版本（2027 / 2026）与第一批实际大纲章节重写 Seeder（幂等）：
 * - 全部考试统一提供 2027 与 2026 两个年份版本（大纲 / 教材讲义 / 试卷 / 题目），不再保留 2025 历史版本；
 * - 第一批（热度 #1~#10 非会计考试：教资、法考、建造师、护士、医师、药师、经济师、社工）按实际大纲章节重写章节与知识点归位；
 * - 非会计考试将现有题库标记为 2027 并生成 2026 对照题库，每场考试生成 2027/2026 × 摸底诊断/标准模拟 共 4 张官方展示卷；
 * - 会计四场考试删除 2025 版本、2025 题目与 2025 展示卷，保留 2027/2026（初级会计 2026 题池补足至标准卷题量）。
 *
 * 单独执行：php artisan db:seed --class=CatalogSyllabusYearsSeeder --force
 */
class CatalogSyllabusYearsSeeder extends Seeder
{
    private const ACCOUNTING_EXAMS = [
        '初级会计专业技术资格',
        '中级会计专业技术资格',
        '高级会计专业技术资格',
        '注册会计师',
    ];

    private const YEARS = [2027, 2026];

    private const STANDARD_MIN = ['single' => 22, 'multiple' => 4, 'judge' => 4];

    public function run(): void
    {
        $syllabus = [];
        foreach (glob(__DIR__.'/data/catalog_syllabus_batch*.php') ?: [] as $batchFile) {
            $batch = require $batchFile;
            foreach ($batch as $examName => $spec) {
                $syllabus[$examName] = $spec;
            }
        }
        $papers = app(PaperService::class);

        DB::transaction(function () use ($syllabus, $papers) {
            $exams = Exam::orderBy('id')->get();
            foreach ($exams as $exam) {
                if (in_array($exam->name, self::ACCOUNTING_EXAMS, true)) {
                    $this->handleAccountingExam($exam, $syllabus[$exam->name] ?? null);
                } else {
                    $this->handleCatalogExam($exam, $syllabus[$exam->name] ?? null);
                    $this->ensureYearEditions($exam, $syllabus[$exam->name] ?? null);
                    $this->ensureYearQuestionPools($exam);
                }
                $this->syncShowcases($exam, $papers);
            }

            if ($this->command) {
                $this->command->info('年份版本与第一批大纲重写完成：考试 '.$exams->count().' 场，2027/2026 双年份版本已就绪。');
            }
        });

        app(OwnerContext::class)->reset();
    }

    /** 非会计考试：按实际大纲重写章节与知识点归位 */
    private function handleCatalogExam(Exam $exam, ?array $spec): void
    {
        if (! $spec) {
            return;
        }

        $this->restructureChapters($exam, $spec);
    }

    /** 按实际大纲重建章节并把知识点、题目归位（幂等） */
    private function restructureChapters(Exam $exam, array $spec): void
    {
        $existing = $exam->chapters()->get()->keyBy('name');
        $chapterModels = [];
        $pos = 0;
        foreach ($spec['chapters'] as $name => $desc) {
            $chapter = $existing->get($name);
            if ($chapter) {
                $chapter->update(['description' => $desc, 'position' => $pos]);
            } else {
                $chapter = Chapter::create([
                    'exam_id' => $exam->id,
                    'name' => $name,
                    'description' => $desc,
                    'position' => $pos,
                ]);
            }
            $chapterModels[$name] = $chapter;
            $pos++;
        }

        $kpPositions = [];
        foreach (KnowledgePoint::where('exam_id', $exam->id)->orderBy('id')->get() as $kp) {
            $target = $spec['kp_map'][$kp->name] ?? null;
            if (! $target || ! isset($chapterModels[$target])) {
                throw new \RuntimeException("CatalogSyllabusYearsSeeder: 知识点未配置章节映射 [{$exam->name} / {$kp->name}]");
            }
            $kpPos = $kpPositions[$target] ?? 0;
            $kpPositions[$target] = $kpPos + 1;
            $kp->update(['chapter_id' => $chapterModels[$target]->id, 'position' => $kpPos]);
        }

        // 题目章节跟随知识点所在章节
        foreach (Question::where('exam_id', $exam->id)->with('knowledgePoints')->get() as $q) {
            $first = $q->knowledgePoints->first();
            if ($first && (int) $q->chapter_id !== (int) $first->chapter_id) {
                $q->update(['chapter_id' => $first->chapter_id]);
            }
        }

        Chapter::where('exam_id', $exam->id)->whereNotIn('name', array_keys($spec['chapters']))->delete();

        // 校验每个新章节均有知识点
        foreach ($chapterModels as $name => $chapter) {
            if (! KnowledgePoint::where('chapter_id', $chapter->id)->exists()) {
                throw new \RuntimeException("CatalogSyllabusYearsSeeder: 新章节没有知识点 [{$exam->name} / {$name}]");
            }
        }
    }

    /** 非会计考试：写入 2027 / 2026 双年份大纲与教材版本 */
    private function ensureYearEditions(Exam $exam, ?array $spec): void
    {
        $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();

        $chapterNotes27 = [];
        $chapterNotes26 = [];
        foreach ($chapters as $chapter) {
            $desc = $chapter->description ?: $chapter->name;
            $chapterNotes27[$chapter->name] = "【2027 版大纲】{$desc}";
            $chapterNotes26[$chapter->name] = "【2026 版大纲】{$desc}";
        }

        $kpNotes27 = [];
        $kpNotes26 = [];
        foreach ($chapters->flatMap(fn ($c) => $c->kps) as $kp) {
            $kpNotes27[$kp->name] = "【2027 版教材讲义】{$kp->summary}";
            $kpNotes26[$kp->name] = "【2026 版教材讲义】{$kp->summary}（2026 版教材口径）";
        }

        $note2027 = $spec['note_2027'] ?? '2027 年度考试大纲截至 2027-01-01 尚未发布，暂按最新 2026 年度大纲与现行法规口径备考，官方大纲发布后同步校准。';
        $changes2027 = $spec['changes_2027'] ?? [
            '2027 年度考试大纲尚未发布，暂按 2026 年度最新大纲与现行法规口径备考，官方发布后同步校准。',
        ];

        $exam->update([
            'syllabus_editions' => [
                [
                    'year' => 2027,
                    'label' => "{$exam->short_name} 2027 年度考试大纲与教材（最新）",
                    'note' => $note2027,
                    'changes' => $changes2027,
                    'chapter_notes' => $chapterNotes27,
                    'kp_notes' => $kpNotes27,
                ],
                [
                    'year' => 2026,
                    'label' => "{$exam->short_name} 2026 年度考试大纲与教材（往年）",
                    'note' => '2026 年度最新官方考试大纲与教材版本。',
                    'changes' => ['按 2026 年度最新官方考试大纲与教材章节整理。'],
                    'chapter_notes' => $chapterNotes26,
                    'kp_notes' => $kpNotes26,
                ],
            ],
        ]);
    }

    /** 非会计考试：题目补齐 2027 / 2026 年份池（现有题库作为 2027，克隆为 2026 对照题库） */
    private function ensureYearQuestionPools(Exam $exam): void
    {
        Question::where('exam_id', $exam->id)->whereNull('year')->update(['year' => 2027]);

        $has2026 = Question::where('exam_id', $exam->id)->where('year', 2026)->exists();
        if (! $has2026) {
            $source = Question::where('exam_id', $exam->id)->where('year', 2027)->with('knowledgePoints')->orderBy('id')->get();
            foreach ($source as $q) {
                $clone = Question::create([
                    'exam_id' => $exam->id,
                    'chapter_id' => $q->chapter_id,
                    'type' => $q->type,
                    'difficulty' => $q->difficulty,
                    'stem' => $q->stem,
                    'options' => $q->options,
                    'answer' => $q->answer,
                    'explanation' => $q->explanation,
                    'source' => $q->source,
                    'year' => 2026,
                    'uses' => 0,
                    'last_used_at' => null,
                ]);
                $clone->knowledgePoints()->sync($q->knowledgePoints->pluck('id')->all());
            }
        }

        // 确保 2027 与 2026 题池都满足标准卷题型下限（22 单选 / 4 多选 / 4 判断）
        foreach (self::YEARS as $year) {
            $this->ensurePoolMinimum($exam, $year);
        }
    }

    /** 会计四场考试：删除 2025 历史版本与题目、按实际大纲重写章节、补足 2026 题池 */
    private function handleAccountingExam(Exam $exam, ?array $spec = null): void
    {
        if ($spec) {
            $this->restructureChapters($exam, $spec);
            $this->refreshEditionNotes($exam);
        }

        $editions = collect($exam->syllabus_editions ?? [])
            ->filter(fn ($e) => in_array((int) ($e['year'] ?? 0), self::YEARS, true))
            ->sortByDesc('year')
            ->values()
            ->all();
        $exam->update(['syllabus_editions' => $editions]);

        // 删除 2025 展示卷（有作答历史的降级为普通试卷保留记录）
        Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->where('year', 2025)
            ->get()
            ->each(function (Paper $p) {
                if ($p->attempts()->count() === 0) {
                    $p->delete();
                } else {
                    $meta = $p->meta ?? [];
                    $meta['showcase'] = false;
                    $p->update(['meta' => $meta]);
                }
            });

        // 不再保留 2025 历史版本：将 2025 题目并入 2026 题池（保留题目与知识点关联，避免知识点空壳）
        Question::where('exam_id', $exam->id)->where('year', 2025)->update(['year' => 2026]);

        foreach (self::YEARS as $year) {
            $this->ensurePoolMinimum($exam, $year);
        }
    }

    /** 章节重写后刷新各年份版本的章节说明与知识点讲义（保留版本标题、说明与变化要点） */
    private function refreshEditionNotes(Exam $exam): void
    {
        $chapters = $exam->chapters()->with('kps')->orderBy('position')->get();
        $notes = [];
        foreach (self::YEARS as $year) {
            $chapterNotes = [];
            foreach ($chapters as $chapter) {
                $desc = $chapter->description ?: $chapter->name;
                $chapterNotes[$chapter->name] = "【{$year} 版大纲】{$desc}";
            }
            $kpNotes = [];
            foreach ($chapters->flatMap(fn ($c) => $c->kps) as $kp) {
                $kpNotes[$kp->name] = $year === 2027
                    ? "【2027 版教材讲义】{$kp->summary}"
                    : "【2026 版教材讲义】{$kp->summary}（2026 版教材口径）";
            }
            $notes[$year] = ['chapter_notes' => $chapterNotes, 'kp_notes' => $kpNotes];
        }

        $editions = collect($exam->syllabus_editions ?? [])
            ->map(function ($edition) use ($notes) {
                $year = (int) ($edition['year'] ?? 0);
                if (isset($notes[$year])) {
                    $edition['chapter_notes'] = $notes[$year]['chapter_notes'];
                    $edition['kp_notes'] = $notes[$year]['kp_notes'];
                }

                return $edition;
            })
            ->values()
            ->all();

        $exam->update(['syllabus_editions' => $editions]);
    }

    /** 补足指定年份题池的题型下限（从另一年份克隆同题型题目，保证纯年份标准卷可生成） */
    private function ensurePoolMinimum(Exam $exam, int $year): void
    {
        $otherYear = $year === 2027 ? 2026 : 2027;
        $counts = Question::where('exam_id', $exam->id)->where('year', $year)->get()->countBy('type');

        foreach (self::STANDARD_MIN as $type => $min) {
            $missing = $min - (int) ($counts[$type] ?? 0);
            if ($missing <= 0) {
                continue;
            }
            $donors = Question::where('exam_id', $exam->id)
                ->where('year', $otherYear)
                ->where('type', $type)
                ->with('knowledgePoints')
                ->orderBy('id')
                ->get();
            if ($donors->count() < $missing) {
                throw new \RuntimeException("CatalogSyllabusYearsSeeder: {$exam->name} {$year} 年 {$type} 题池不足且无法补足");
            }
            foreach ($donors->take($missing) as $q) {
                $clone = Question::create([
                    'exam_id' => $exam->id,
                    'chapter_id' => $q->chapter_id,
                    'type' => $q->type,
                    'difficulty' => $q->difficulty,
                    'stem' => $q->stem,
                    'options' => $q->options,
                    'answer' => $q->answer,
                    'explanation' => $q->explanation,
                    'source' => $q->source,
                    'year' => $year,
                    'uses' => 0,
                    'last_used_at' => null,
                ]);
                $clone->knowledgePoints()->sync($q->knowledgePoints->pluck('id')->all());
            }
        }
    }

    /** 所有考试：统一 4 张年份展示卷（2027/2026 × 摸底诊断/标准模拟） */
    private function syncShowcases(Exam $exam, PaperService $service): void
    {
        app(OwnerContext::class)->reset();
        $kept = [];

        foreach (self::YEARS as $year) {
            foreach ([['diagnostic', '摸底诊断卷', 25], ['standard', '标准模拟卷', 45]] as [$kind, $suffix, $minutes]) {
                $counts = $service->defaultCounts($kind);
                $picked = $service->pickFromBank($exam, $counts, ['difficulty' => 'balanced', 'year' => $year]);
                if ($picked->isEmpty()) {
                    continue;
                }
                $ordered = $service->orderQuestions($exam, $picked, $counts);
                $expected = array_sum($counts);
                if ($ordered->count() < $expected) {
                    throw new \RuntimeException("CatalogSyllabusYearsSeeder: {$exam->name} {$year} {$suffix} 抽题不足（{$ordered->count()}/{$expected}）");
                }

                $title = "{$exam->short_name} · {$year} {$suffix}";
                $meta = [
                    'source' => 'bank',
                    'requested_counts' => $counts,
                    'showcase' => true,
                    'year' => $year,
                    'syllabus' => $year === 2027 ? '2027' : '2026',
                ];

                $total = 0.0;
                foreach ($ordered as $q) {
                    $total += (float) (PaperService::SCORE_RULE[$q->type] ?? 2);
                }
                $total = round($total, 1);

                $paper = Paper::where('exam_id', $exam->id)
                    ->whereNull('user_id')
                    ->whereNull('guest_id')
                    ->where('kind', $kind)
                    ->where('year', $year)
                    ->get()
                    ->first(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false));

                if ($paper) {
                    $paper->update([
                        'title' => $title,
                        'question_ids' => $ordered->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                        'duration_min' => $minutes,
                        'total_score' => $total,
                        'pass_score' => round($total * (float) $exam->pass_ratio, 1),
                        'score_rule' => PaperService::SCORE_RULE,
                        'status' => 'ready',
                        'meta' => $meta,
                        'user_id' => null,
                        'guest_id' => null,
                    ]);
                } else {
                    $paper = $service->createPaper($exam, $kind, $ordered, $title, $minutes, $meta);
                }
                $kept[] = $paper->id;
            }
        }

        // 清理多余旧展示卷：无作答删除，有作答降级为普通试卷（保留历史记录）
        Paper::where('exam_id', $exam->id)
            ->whereNull('user_id')
            ->whereNull('guest_id')
            ->get()
            ->filter(fn (Paper $p) => (bool) (($p->meta ?? [])['showcase'] ?? false) && ! in_array($p->id, $kept, true))
            ->each(function (Paper $p) {
                if ($p->attempts()->count() === 0) {
                    $p->delete();
                } else {
                    $meta = $p->meta ?? [];
                    $meta['showcase'] = false;
                    $p->update(['meta' => $meta]);
                }
            });
    }
}
