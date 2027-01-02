<?php

namespace App\Filament\Pages;

use App\Models\Exam;
use App\Services\Quality\QuestionAuditService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * 题库巡检：重复题干、缺解析 / 缺知识点 / 缺年份、按考试的题量覆盖率，可一键导出问题清单 CSV。
 */
class QuestionAudit extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = '题库管理';

    protected static ?string $navigationLabel = '题库巡检';

    protected static ?string $title = '题库巡检';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.question-audit';

    public ?int $examId = null;

    /** @var array<string, mixed>|null */
    public ?array $report = null;

    public function mount(): void
    {
        $this->runAudit();
    }

    public function updatedExamId(): void
    {
        $this->runAudit();
    }

    public function runAudit(): void
    {
        // 页面状态只保留摘要 / 覆盖率 / Top 重复组，不携带完整问题清单，避免 Livewire 负载过大
        $this->report = app(QuestionAuditService::class)->report($this->examId, false);
    }

    public function exportCsv(): StreamedResponse
    {
        $service = app(QuestionAuditService::class);
        $report = $service->report($this->examId, true);
        $csv = $service->issuesCsv($report);
        $filename = 'question-audit-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<int, string>
     */
    public function getExamsProperty(): Collection
    {
        return Exam::query()->orderBy('id')->pluck('name', 'id');
    }
}
