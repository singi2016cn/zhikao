<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\Paper;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Services\Quality\QuestionAuditService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 非会计重点考试 2026 题池去克隆 Seeder（幂等）：
 * - 读取 database/seeders/data/exams_2026/*.php 独立编写的 2026 题目（与 2027 题池题干不重复）；
 * - 校验题型下限（22 单选 / 4 多选 / 4 判断）、知识点合法性与全覆盖、跨年题干不重复；
 * - 替换该考试 2026 题池并重建 2026 年的摸底诊断卷 / 标准模拟卷展示卷。
 *
 * 单独执行：php artisan db:seed --class=NonAccounting2026Seeder --force
 */
class NonAccounting2026Seeder extends Seeder
{
    /** 与 CatalogExamSeeder::FILES 对应：按报考热度分批去克隆（法考已单独去重，此处不含） */
    public const FILES = [
        // 第一批：热度 #1 ~ #12 的非会计重点考试
        '01_teacher.php',        // 教师资格 #1
        '04_constructor.php',    // 建造师 #4
        '06_nurse.php',          // 护士 #5
        '07_physician.php',      // 执业医师 #6
        '10_pharmacist.php',     // 执业药师 #7
        '09_economist.php',      // 经济师 #9
        '08_social_worker.php',  // 社工 #10
        '11_supervisor.php',     // 监理 #11
        '12_cost_engineer.php',  // 造价 #12
        // 第二批：热度 #13 ~ #21
        '13_safety_engineer.php',     // 注册安全工程师 #13
        '14_fire_engineer.php',       // 注册消防工程师 #14
        '15_architect.php',           // 注册建筑师 #15
        '16_real_estate_appraiser.php', // 房地产估价师 #16
        '17_urban_planner.php',       // 注册城乡规划师 #17
        '18_patent_agent.php',        // 专利代理师 #18
        '19_tour_guide.php',          // 导游资格 #19
        '20_performance_broker.php',  // 演出经纪人员资格 #20
        '21_crew.php',                // 船员资格 #21
        // 第三批：热度 #22 ~ #30
        '22_veterinarian.php',        // 执业兽医资格考试 #22
        '23_ship_surveyor.php',       // 注册验船师 #23
        '24_journalist.php',          // 新闻记者职业资格 #24
        '25_broadcaster.php',         // 广播电视播音员主持人资格 #25
        '26_surveyor.php',            // 注册测绘师 #26
        '27_nuclear_safety.php',      // 注册核安全工程师 #27
        '28_metrologist.php',         // 注册计量师 #28
        '29_special_equipment.php',   // 特种设备检验检测人员资格 #29
        '30_design_engineer.php',     // 勘察设计注册工程师 #30
        // 第四批：热度 #31 ~ #40（#38 软考中级由 DemoExamSeeder 创建，另行处理）
        '31_auctioneer.php',          // 拍卖师 #31
        '32_aviation_personnel.php',  // 航空人员资格 #32
        '33_maternal_health.php',     // 母婴保健技术服务人员资格 #33
        '34_nde_personnel.php',       // 核安全设备无损检验人员资格 #34
        '35_reactor_operator.php',    // 核设施操纵人员资格 #35
        '36_notary.php',              // 中国委托公证人资格（香港、澳门） #36
        '37_tax_advisor.php',         // 税务师 #37
        '39_asset_appraiser.php',     // 资产评估师 #39
        '40_auditor.php',             // 审计专业技术资格 #40
        // 第五批：热度 #41 ~ #49
        '41_real_estate_broker.php',  // 房地产经纪专业人员职业资格 #41
        '42_securities_fund.php',     // 证券期货基金业从业人员资格 #42
        '43_banker.php',              // 银行业专业人员职业资格 #43
        '44_eia_engineer.php',        // 环境影响评价工程师 #44
        '45_health_technical.php',    // 卫生专业技术资格 #45
        '46_telecom_engineer.php',    // 通信专业技术人员职业资格 #46
        '47_translator.php',          // 翻译专业资格 #47
        '48_statistician.php',        // 统计专业技术资格 #48
        '49_editor.php',              // 出版专业技术人员职业资格 #49
        // 第六批：热度 #50 ~ #58
        '50_consulting_engineer.php', // 工程咨询（投资）专业技术人员职业资格 #50
        '51_mining_rights_appraiser.php', // 矿业权评估师 #51
        '52_real_estate_registrar.php', // 不动产登记代理专业人员职业资格 #52
        '53_hydraulic_inspector.php', // 水利工程质量检测员资格 #53
        '54_transport_tester.php',    // 公路水运工程试验检测专业技术人员职业资格 #54
        '55_equipment_supervisor.php', // 设备监理师 #55
        '56_certification_personnel.php', // 认证人员职业资格 #56
        '57_actuary.php',             // 精算师 #57
        '58_vehicle_inspector.php',   // 机动车检测维修专业技术人员职业资格 #58
    ];

    private const TYPE_MIN = ['single' => 22, 'multiple' => 4, 'judge' => 4];

    public function run(): void
    {
        $papers = app(PaperService::class);
        foreach (self::FILES as $file) {
            $this->seedFile($file, $papers);
        }
        app(OwnerContext::class)->reset();

        if ($this->command) {
            $this->command->info('非会计重点考试 2026 题池去克隆完成：'.count(self::FILES).' 场考试。');
        }
    }

    private function seedFile(string $file, PaperService $papers): void
    {
        $basePath = __DIR__.'/data/exams/'.$file;
        $newPath = __DIR__.'/data/exams_2026/'.$file;
        if (! is_file($basePath) || ! is_file($newPath)) {
            throw new RuntimeException("NonAccounting2026Seeder: 数据文件不存在 [{$file}]");
        }

        $base = require $basePath;
        $rows = require $newPath;
        $examName = $base['exam']['name'] ?? '';
        $exam = Exam::where('name', $examName)->first();
        if (! $exam) {
            throw new RuntimeException("NonAccounting2026Seeder: 考试不存在 [{$examName}]");
        }

        // 章节可能按实际大纲重排过：按数据库当前知识点定位（知识点名称与数据文件一致），题目章节跟随首个知识点
        $dbKps = $exam->knowledgePoints()->get();
        $kpIdByName = $dbKps->mapWithKeys(fn ($kp) => [$kp->name => (int) $kp->id])->all();
        $kpChapterByName = $dbKps->mapWithKeys(fn ($kp) => [$kp->name => (int) $kp->chapter_id])->all();
        $chapterIndexCount = count($base['syllabus']);

        $stems2027 = Question::where('exam_id', $exam->id)->where('year', 2027)->pluck('stem')
            ->mapWithKeys(fn ($stem) => [QuestionAuditService::normalizeStem((string) $stem) => true])->all();

        $typeCounts = ['single' => 0, 'multiple' => 0, 'judge' => 0];
        $newStems = [];
        $coveredKps = [];
        foreach ($rows as $index => $row) {
            if (count($row) !== 8) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1).' 行字段数不是 8');
            }
            [$ci, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
            if (! is_int($ci) || $ci < 0 || $ci >= $chapterIndexCount) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1)." 行章节下标无效 [{$ci}]");
            }
            if (! in_array($type, ['single', 'multiple', 'judge'], true)) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1)." 行题型无效 [{$type}]");
            }
            foreach ($kpNames as $kpName) {
                if (! isset($kpIdByName[$kpName])) {
                    throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1)." 行知识点不存在 [{$kpName}]");
                }
                $coveredKps[$kpName] = true;
            }
            if ($type !== 'judge' && (! is_array($options) || count($options) !== 4)) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1).' 行选项数量不是 4');
            }
            $norm = QuestionAuditService::normalizeStem((string) $stem);
            if ($norm === '') {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1).' 行题干为空');
            }
            if (isset($stems2027[$norm])) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1)." 行题干与 2027 重复 [{$stem}]");
            }
            if (isset($newStems[$norm])) {
                throw new RuntimeException("NonAccounting2026Seeder: {$file} 第 ".($index + 1)." 行题干在 2026 题池内重复 [{$stem}]");
            }
            $newStems[$norm] = true;
            $typeCounts[$type]++;
        }

        foreach (self::TYPE_MIN as $type => $min) {
            if ($typeCounts[$type] < $min) {
                throw new RuntimeException("NonAccounting2026Seeder: {$examName} 2026 年 {$type} 题量不足（{$typeCounts[$type]}/{$min}）");
            }
        }
        $missingKps = array_diff(array_keys($kpIdByName), array_keys($coveredKps));
        if ($missingKps !== []) {
            throw new RuntimeException("NonAccounting2026Seeder: {$examName} 2026 题池未覆盖知识点 [".implode('、', $missingKps).']');
        }

        DB::transaction(function () use ($exam, $rows, $kpIdByName, $kpChapterByName) {
            // 删除旧 2026（及历史 2025）题池
            foreach (Question::where('exam_id', $exam->id)->whereIn('year', [2026, 2025])->get() as $q) {
                $q->knowledgePoints()->detach();
                $q->delete();
            }

            foreach ($rows as $row) {
                [$ci, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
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
                    'chapter_id' => $kpChapterByName[$kpNames[0]],
                    'type' => $type,
                    'difficulty' => $difficulty,
                    'stem' => $stem,
                    'options' => $options,
                    'answer' => $answer,
                    'explanation' => $explanation,
                    'source' => 'bank',
                    'year' => 2026,
                    'uses' => 0,
                    'last_used_at' => null,
                ]);
                $question->knowledgePoints()->sync(array_map(fn ($name) => $kpIdByName[$name], $kpNames));
            }
        });

        $this->syncShowcases2026($exam, $papers);
    }

    /** 用新的 2026 题池重建 2026 年摸底诊断卷与标准模拟卷（保持展示卷标记） */
    private function syncShowcases2026(Exam $exam, PaperService $service): void
    {
        app(OwnerContext::class)->reset();

        foreach ([['diagnostic', '摸底诊断卷', 25], ['standard', '标准模拟卷', 45]] as [$kind, $suffix, $minutes]) {
            $counts = $service->defaultCounts($kind);
            $picked = $service->pickFromBank($exam, $counts, ['difficulty' => 'balanced', 'year' => 2026]);
            $ordered = $service->orderQuestions($exam, $picked, $counts);
            $expected = array_sum($counts);
            if ($ordered->count() < $expected) {
                throw new RuntimeException("NonAccounting2026Seeder: {$exam->name} 2026 {$suffix} 抽题不足（{$ordered->count()}/{$expected}）");
            }

            $title = "{$exam->short_name} · 2026 {$suffix}";
            $meta = [
                'source' => 'bank',
                'requested_counts' => $counts,
                'showcase' => true,
                'year' => 2026,
                'syllabus' => '2026',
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
                ->where('year', 2026)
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
                $service->createPaper($exam, $kind, $ordered, $title, $minutes, $meta);
            }
        }
    }
}
