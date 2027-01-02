<?php

namespace App\Services\Quality;

use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\Question;

/**
 * 题库巡检：重复题干、缺解析 / 缺知识点 / 缺年份、按考试的题量与知识点覆盖统计。
 * 只读扫描，不修改任何题目数据。
 */
class QuestionAuditService
{
    public const ISSUE_LABELS = [
        'duplicate_stem' => '重复题干',
        'missing_explanation' => '缺解析',
        'missing_knowledge_point' => '未关联知识点',
        'missing_year' => '缺年份',
        'missing_chapter' => '缺章节',
    ];

    /**
     * @return array{
     *     summary: array<string, int|float|string>,
     *     duplicates: array<int, array<string, mixed>>,
     *     coverage: array<int, array<string, mixed>>,
     *     issues: array<int, array<string, mixed>>
     * }
     */
    public function report(?int $examId = null, bool $withIssues = true): array
    {
        $examQuery = Exam::query()->orderBy('id');
        if ($examId !== null) {
            $examQuery->whereKey($examId);
        }
        $exams = $examQuery->get(['id', 'name', 'directory_item_id']);
        $examIds = $exams->pluck('id')->all();
        $examNames = $exams->pluck('name', 'id')->all();

        $kpCounts = KnowledgePoint::query()
            ->whereIn('exam_id', $examIds)
            ->selectRaw('exam_id, count(*) as total')
            ->groupBy('exam_id')
            ->pluck('total', 'exam_id')
            ->all();

        $perExam = [];
        foreach ($examIds as $id) {
            $perExam[$id] = [
                'exam_id' => (int) $id,
                'exam_name' => (string) ($examNames[$id] ?? ('考试 #'.$id)),
                'questions' => 0,
                'knowledge_points' => (int) ($kpCounts[$id] ?? 0),
                'missing_explanation' => 0,
                'missing_knowledge_point' => 0,
                'missing_year' => 0,
                'missing_chapter' => 0,
                'duplicate_questions' => 0,
                'years' => [],
            ];
        }

        /** @var array<string, array{stem: string, ids: array<int, int>, exam_ids: array<int, bool>}> $stems */
        $stems = [];
        $totalQuestions = 0;

        Question::query()
            ->whereIn('exam_id', $examIds)
            ->withCount('knowledgePoints')
            ->select(['id', 'exam_id', 'chapter_id', 'year', 'stem', 'explanation'])
            ->orderBy('id')
            ->chunkById(1000, function ($rows) use (&$perExam, &$stems, &$totalQuestions) {
                foreach ($rows as $row) {
                    $examId = (int) $row->exam_id;
                    if (! isset($perExam[$examId])) {
                        continue;
                    }
                    $totalQuestions++;
                    $perExam[$examId]['questions']++;
                    if ($row->year !== null) {
                        $perExam[$examId]['years'][(int) $row->year] = true;
                    } else {
                        $perExam[$examId]['missing_year']++;
                    }
                    if ($row->chapter_id === null) {
                        $perExam[$examId]['missing_chapter']++;
                    }
                    if ($row->knowledge_points_count === 0) {
                        $perExam[$examId]['missing_knowledge_point']++;
                    }
                    if (trim((string) $row->explanation) === '') {
                        $perExam[$examId]['missing_explanation']++;
                    }

                    $key = self::normalizeStem((string) $row->stem);
                    if ($key === '') {
                        continue;
                    }
                    if (! isset($stems[$key])) {
                        $stems[$key] = [
                            'stem' => mb_strimwidth(trim((string) $row->stem), 0, 80, '…'),
                            'ids' => [],
                            'exam_ids' => [],
                        ];
                    }
                    $stems[$key]['ids'][] = (int) $row->id;
                    $stems[$key]['exam_ids'][$examId] = true;
                }
            });

        $duplicateGroups = [];
        $duplicateQuestionIds = [];
        foreach ($stems as $group) {
            if (count($group['ids']) <= 1) {
                continue;
            }
            $duplicateGroups[] = [
                'stem' => $group['stem'],
                'count' => count($group['ids']),
                'question_ids' => $group['ids'],
                'exam_ids' => array_keys($group['exam_ids']),
                'cross_exam' => count($group['exam_ids']) > 1,
            ];
            foreach ($group['ids'] as $id) {
                $duplicateQuestionIds[$id] = true;
            }
        }
        usort($duplicateGroups, fn (array $a, array $b): int => [$b['count'], $b['cross_exam']] <=> [$a['count'], $a['cross_exam']]);

        $duplicateQuestionExam = [];
        Question::query()->whereIn('id', array_keys($duplicateQuestionIds))->get(['id', 'exam_id'])->each(function ($q) use (&$duplicateQuestionExam, &$perExam) {
            $examId = (int) $q->exam_id;
            $duplicateQuestionExam[(int) $q->id] = $examId;
            if (isset($perExam[$examId])) {
                $perExam[$examId]['duplicate_questions']++;
            }
        });

        $coverage = [];
        foreach ($perExam as $row) {
            $years = array_keys($row['years']);
            sort($years);
            $coverage[] = [
                'exam_id' => $row['exam_id'],
                'exam_name' => $row['exam_name'],
                'questions' => $row['questions'],
                'knowledge_points' => $row['knowledge_points'],
                'avg_per_kp' => round($row['questions'] / max(1, $row['knowledge_points']), 2),
                'years' => $years,
                'missing_explanation' => $row['missing_explanation'],
                'missing_knowledge_point' => $row['missing_knowledge_point'],
                'missing_year' => $row['missing_year'],
                'missing_chapter' => $row['missing_chapter'],
                'duplicate_questions' => $row['duplicate_questions'],
            ];
        }
        usort($coverage, fn (array $a, array $b): int => [$a['avg_per_kp'], $a['questions']] <=> [$b['avg_per_kp'], $b['questions']]);

        // 问题清单（用于导出 CSV / 命令行 --json；后台页面默认不生成，避免 Livewire 状态过大）
        $issues = [];
        if ($withIssues) {
            foreach ($duplicateGroups as $group) {
                foreach ($group['question_ids'] as $qid) {
                    $examId = $duplicateQuestionExam[$qid] ?? 0;
                    $issues[] = [
                        'type' => 'duplicate_stem',
                        'exam_id' => $examId,
                        'exam_name' => (string) ($examNames[$examId] ?? ''),
                        'question_id' => $qid,
                        'detail' => sprintf('同题干共 %d 题（ID: %s）；%s', $group['count'], implode(',', $group['question_ids']), $group['stem']),
                    ];
                }
            }
            Question::query()
                ->whereIn('exam_id', $examIds)
                ->withCount('knowledgePoints')
                ->select(['id', 'exam_id', 'chapter_id', 'year', 'stem', 'explanation'])
                ->orderBy('id')
                ->chunkById(1000, function ($rows) use (&$issues, $examNames) {
                    foreach ($rows as $row) {
                        $examId = (int) $row->exam_id;
                        $examName = (string) ($examNames[$examId] ?? '');
                        $preview = mb_strimwidth(trim((string) $row->stem), 0, 60, '…');
                        if (trim((string) $row->explanation) === '') {
                            $issues[] = ['type' => 'missing_explanation', 'exam_id' => $examId, 'exam_name' => $examName, 'question_id' => (int) $row->id, 'detail' => $preview];
                        }
                        if ($row->knowledge_points_count === 0) {
                            $issues[] = ['type' => 'missing_knowledge_point', 'exam_id' => $examId, 'exam_name' => $examName, 'question_id' => (int) $row->id, 'detail' => $preview];
                        }
                        if ($row->year === null) {
                            $issues[] = ['type' => 'missing_year', 'exam_id' => $examId, 'exam_name' => $examName, 'question_id' => (int) $row->id, 'detail' => $preview];
                        }
                        if ($row->chapter_id === null) {
                            $issues[] = ['type' => 'missing_chapter', 'exam_id' => $examId, 'exam_name' => $examName, 'question_id' => (int) $row->id, 'detail' => $preview];
                        }
                    }
                });
        }

        $totalKps = array_sum($kpCounts);
        $issueCount = count($duplicateQuestionIds)
            + array_sum(array_column($coverage, 'missing_explanation'))
            + array_sum(array_column($coverage, 'missing_knowledge_point'))
            + array_sum(array_column($coverage, 'missing_year'))
            + array_sum(array_column($coverage, 'missing_chapter'));
        $summary = [
            'generated_at' => now()->toIso8601String(),
            'exam_id' => $examId,
            'exams' => count($examIds),
            'questions' => $totalQuestions,
            'knowledge_points' => (int) $totalKps,
            'avg_per_kp' => round($totalQuestions / max(1, (int) $totalKps), 2),
            'duplicate_groups' => count($duplicateGroups),
            'duplicate_questions' => count($duplicateQuestionIds),
            'missing_explanation' => array_sum(array_column($coverage, 'missing_explanation')),
            'missing_knowledge_point' => array_sum(array_column($coverage, 'missing_knowledge_point')),
            'missing_year' => array_sum(array_column($coverage, 'missing_year')),
            'missing_chapter' => array_sum(array_column($coverage, 'missing_chapter')),
            'issues' => $issueCount,
        ];

        return [
            'summary' => $summary,
            'duplicates' => array_slice($duplicateGroups, 0, 50),
            'coverage' => $coverage,
            'issues' => $issues,
        ];
    }

    /**
     * 把问题清单转为带 BOM 的 CSV 文本（方便 Excel 直接打开）。
     */
    public function issuesCsv(array $report): string
    {
        $lines = ["\xEF\xBB\xBF类型,考试ID,考试名称,题目ID,详情"];
        foreach ($report['issues'] ?? [] as $issue) {
            $type = self::ISSUE_LABELS[$issue['type']] ?? $issue['type'];
            $row = [
                $type,
                (string) ($issue['exam_id'] ?? ''),
                (string) ($issue['exam_name'] ?? ''),
                (string) ($issue['question_id'] ?? ''),
                (string) ($issue['detail'] ?? ''),
            ];
            $lines[] = implode(',', array_map(fn (string $v): string => '"'.str_replace('"', '""', $v).'"', $row));
        }

        return implode("\r\n", $lines)."\r\n";
    }

    public static function normalizeStem(string $stem): string
    {
        $text = mb_strtolower(trim($stem));
        $text = preg_replace('/[\s\x{3000}]+/u', '', $text) ?? $text;

        return $text;
    }
}
