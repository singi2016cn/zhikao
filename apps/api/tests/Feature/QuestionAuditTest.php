<?php

namespace Tests\Feature;

use App\Filament\Pages\QuestionAudit;
use App\Models\Question;
use App\Models\User;
use App\Services\Quality\QuestionAuditService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 题库巡检（服务 / 命令 / 后台页面）测试：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 php artisan test --filter=QuestionAuditTest
 */
class QuestionAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions')) {
            $this->markTestSkipped('请使用已迁移并导入题库的 PostgreSQL 库运行本测试。');
        }
    }

    public function test_audit_service_reports_duplicates_and_coverage(): void
    {
        $service = app(QuestionAuditService::class);
        // 全库摘要不生成完整问题清单，避免测试进程内存占用过高
        $report = $service->report(null, false);

        $this->assertArrayHasKey('summary', $report);
        $this->assertArrayHasKey('coverage', $report);
        $this->assertArrayHasKey('duplicates', $report);
        $this->assertSame([], $report['issues']);

        $summary = $report['summary'];
        $this->assertGreaterThan(0, $summary['exams']);
        $this->assertGreaterThan(0, $summary['questions']);
        $this->assertGreaterThan(0, $summary['knowledge_points']);
        // 当前 2026 题池由 2027 克隆而来，应能检出大量重复题干
        $this->assertGreaterThan(0, $summary['duplicate_groups']);
        $this->assertGreaterThan(0, $summary['duplicate_questions']);
        $this->assertNotEmpty($report['duplicates']);
        $this->assertTrue($report['duplicates'][0]['cross_exam']);
        $this->assertCount($summary['exams'], $report['coverage']);
        $this->assertSame($summary['questions'], array_sum(array_column($report['coverage'], 'questions')));

        // 指定单个考试时只统计该考试，并可生成问题清单 CSV
        $singleExamId = $report['coverage'][0]['exam_id'];
        $single = $service->report($singleExamId, true);
        $this->assertSame(1, $single['summary']['exams']);
        $this->assertSame($report['coverage'][0]['questions'], $single['summary']['questions']);
        $this->assertNotEmpty($single['issues']);
        $csv = $service->issuesCsv($single);
        $this->assertStringContainsString('类型,考试ID,考试名称,题目ID,详情', $csv);
        $this->assertStringContainsString('重复题干', $csv);
    }

    public function test_audit_command_supports_json_and_export(): void
    {
        // 用单个考试验证命令输出，避免全库 5000+ 条问题清单把测试进程的默认 128M 内存撑爆
        $examId = (int) Question::query()->orderBy('id')->value('exam_id');

        Artisan::call('questions:audit', ['--exam' => $examId, '--json' => true]);
        $output = Artisan::output();
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('summary', $decoded);
        $this->assertSame(1, $decoded['summary']['exams']);
        $this->assertGreaterThan(0, $decoded['summary']['questions']);

        $path = sys_get_temp_dir().'/zhikao-question-audit-'.uniqid().'.csv';
        Artisan::call('questions:audit', ['--exam' => $examId, '--export' => $path]);
        $this->assertFileExists($path);
        $content = (string) file_get_contents($path);
        $this->assertStringContainsString('重复题干', $content);
        @unlink($path);
    }

    public function test_admin_can_open_audit_page(): void
    {
        $admin = User::create([
            'name' => '巡检管理员',
            'email' => 'audit-admin-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        $this->actingAs($admin);

        $this->get(QuestionAudit::getUrl())
            ->assertOk()
            ->assertSee('题库巡检')
            ->assertSee('导出问题清单 CSV')
            ->assertSee('重复题干');

        // 非管理员不能访问
        auth()->logout();
        $normal = User::create([
            'name' => '普通用户',
            'email' => 'audit-user-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => false,
        ]);
        $this->actingAs($normal)->get(QuestionAudit::getUrl())->assertForbidden();
    }
}
