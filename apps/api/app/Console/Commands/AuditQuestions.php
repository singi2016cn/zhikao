<?php

namespace App\Console\Commands;

use App\Services\Quality\QuestionAuditService;
use Illuminate\Console\Command;

class AuditQuestions extends Command
{
    protected $signature = 'questions:audit
        {--exam= : 只巡检指定考试 ID}
        {--json : 以 JSON 输出完整巡检结果}
        {--export= : 把问题清单导出为 CSV 文件（指定路径）}';

    protected $description = '巡检题库质量：重复题干、缺解析 / 缺知识点 / 缺年份 / 缺章节、按考试覆盖率';

    public function handle(QuestionAuditService $service): int
    {
        $examOption = $this->option('exam');
        $examId = $examOption !== null && $examOption !== '' ? (int) $examOption : null;
        $report = $service->report($examId);

        if ($export = $this->option('export')) {
            $path = (string) $export;
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            file_put_contents($path, $service->issuesCsv($report));
            $this->info("问题清单已导出：{$path}（".count($report['issues']).' 条）');
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $summary = $report['summary'];
        $this->table(['指标', '数值'], [
            ['巡检范围考试数', $summary['exams']],
            ['题目总数', $summary['questions']],
            ['知识点总数', $summary['knowledge_points']],
            ['平均每知识点题量', $summary['avg_per_kp']],
            ['重复题干组数', $summary['duplicate_groups']],
            ['涉及重复题目的题数', $summary['duplicate_questions']],
            ['缺解析', $summary['missing_explanation']],
            ['未关联知识点', $summary['missing_knowledge_point']],
            ['缺年份', $summary['missing_year']],
            ['缺章节', $summary['missing_chapter']],
            ['问题清单总条数', $summary['issues']],
        ]);

        if ($report['coverage'] !== []) {
            $rows = array_map(fn (array $row): array => [
                $row['exam_id'],
                mb_strimwidth($row['exam_name'], 0, 20, '…'),
                $row['questions'],
                $row['knowledge_points'],
                $row['avg_per_kp'],
                implode('/', $row['years']) ?: '—',
                $row['missing_explanation'],
                $row['missing_knowledge_point'],
                $row['duplicate_questions'],
            ], array_slice($report['coverage'], 0, 15));
            $this->info('题量覆盖最低的考试（Top 15，完整列表用 --json 或后台题库巡检查看）：');
            $this->table(['考试ID', '考试名称', '题数', '知识点', '题/知识点', '年份', '缺解析', '缺知识点', '重复题'], $rows);
        }

        if ($report['duplicates'] !== []) {
            $rows = array_map(fn (array $group): array => [
                $group['count'],
                $group['cross_exam'] ? '是' : '否',
                implode(',', $group['exam_ids']),
                $group['stem'],
            ], array_slice($report['duplicates'], 0, 10));
            $this->info('重复题干 Top 10：');
            $this->table(['重复题数', '跨考试', '考试ID', '题干预览'], $rows);
        }

        return self::SUCCESS;
    }
}
