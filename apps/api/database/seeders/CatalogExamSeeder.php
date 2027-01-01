<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\Question;
use App\Services\Learning\PaperService;
use App\Support\OwnerContext;
use Illuminate\Database\Seeder;

/**
 * 按报考热度顺序，把《国家职业资格目录》里已备好考纲与题库的职业资格上线为可学习的考试。
 *
 * 每个考试一份数据文件：database/seeders/data/exams/*.php
 *   directory  => [track, seq]            对应目录条目（必须存在）
 *   exam       => [name, short_name, ...] 考试基本信息
 *   syllabus   => [[name, description, kps => [[名称, 概要, 重要度 1-3], ...]], ...]
 *   questions  => [[章节下标(0-based), [知识点名称...], 题型, 难度1-5, 题干, 选项|null, 答案, 解析], ...]
 *   hot_papers => [[kind, title, minutes], ...]  公开展示卷（首页热门试卷 / 模拟考试页可见）
 *
 * FILES 的顺序即上线顺序（与 DirectorySeeder::POPULARITY 的热度排名一致），新批次按热度往后追加即可。
 */
class CatalogExamSeeder extends Seeder
{
    public const FILES = [
        '01_teacher.php',      // 热度 #1 教师资格
        '02_legal.php',        // 热度 #2 法律职业资格
        '03_cpa.php',          // 热度 #3 注册会计师
        '04_constructor.php',  // 热度 #4 建造师
        '06_nurse.php',        // 热度 #5 护士执业资格
        '07_physician.php',    // 热度 #6 执业医师
        '10_pharmacist.php',   // 热度 #7 执业药师
        '05_accounting.php',   // 热度 #8 会计专业技术资格
        '09_economist.php',    // 热度 #9 经济专业技术资格
        '08_social_worker.php', // 热度 #10 社会工作者职业资格

        // 第二批：热度 #11 ~ #20
        '11_supervisor.php',            // 热度 #11 监理工程师
        '12_cost_engineer.php',         // 热度 #12 造价工程师
        '13_safety_engineer.php',       // 热度 #13 注册安全工程师
        '14_fire_engineer.php',         // 热度 #14 注册消防工程师
        '15_architect.php',             // 热度 #15 注册建筑师
        '16_real_estate_appraiser.php', // 热度 #16 房地产估价师
        '17_urban_planner.php',         // 热度 #17 注册城乡规划师
        '18_patent_agent.php',          // 热度 #18 专利代理师
        '19_tour_guide.php',            // 热度 #19 导游资格
        '20_performance_broker.php',    // 热度 #20 演出经纪人员资格

        // 第三批：热度 #21 ~ #51（#38 软考中级由 DemoExamSeeder 创建）
        '21_crew.php',                  // 热度 #21 船员资格
        '22_veterinarian.php',          // 热度 #22 执业兽医资格考试
        '23_ship_surveyor.php',         // 热度 #23 注册验船师
        '24_journalist.php',            // 热度 #24 新闻记者职业资格
        '25_broadcaster.php',           // 热度 #25 广播电视播音员主持人资格
        '26_surveyor.php',              // 热度 #26 注册测绘师
        '27_nuclear_safety.php',        // 热度 #27 注册核安全工程师
        '28_metrologist.php',           // 热度 #28 注册计量师
        '29_special_equipment.php',     // 热度 #29 特种设备检验检测人员资格
        '30_design_engineer.php',       // 热度 #30 勘察设计注册工程师
        '31_auctioneer.php',            // 热度 #31 拍卖师
        '32_aviation_personnel.php',    // 热度 #32 航空人员资格
        '33_maternal_health.php',       // 热度 #33 母婴保健技术服务人员资格
        '34_nde_personnel.php',         // 热度 #34 核安全设备无损检验人员资格
        '35_reactor_operator.php',      // 热度 #35 核设施操纵人员资格
        '36_notary.php',                // 热度 #36 中国委托公证人资格（香港、澳门）
        '37_tax_advisor.php',           // 热度 #37 税务师
        '39_asset_appraiser.php',       // 热度 #39 资产评估师
        '40_auditor.php',               // 热度 #40 审计专业技术资格
        '41_real_estate_broker.php',    // 热度 #41 房地产经纪专业人员职业资格
        '42_securities_fund.php',       // 热度 #42 证券期货基金业从业人员资格
        '43_banker.php',                // 热度 #43 银行业专业人员职业资格
        '44_eia_engineer.php',          // 热度 #44 环境影响评价工程师
        '45_health_technical.php',      // 热度 #45 卫生专业技术资格
        '46_telecom_engineer.php',      // 热度 #46 通信专业技术人员职业资格
        '47_translator.php',            // 热度 #47 翻译专业资格
        '48_statistician.php',          // 热度 #48 统计专业技术资格
        '49_editor.php',                // 热度 #49 出版专业技术人员职业资格
        '50_consulting_engineer.php',   // 热度 #50 工程咨询（投资）专业技术人员职业资格
        '51_mining_rights_appraiser.php', // 热度 #51 矿业权评估师

        // 第四批：热度 #52 ~ #73（含 13 项技能人员职业资格）
        '52_real_estate_registrar.php',      // 热度 #52 不动产登记代理专业人员职业资格
        '53_hydraulic_inspector.php',        // 热度 #53 水利工程质量检测员资格
        '54_transport_tester.php',           // 热度 #54 公路水运工程试验检测专业技术人员职业资格
        '55_equipment_supervisor.php',       // 热度 #55 设备监理师
        '56_certification_personnel.php',    // 热度 #56 认证人员职业资格
        '57_actuary.php',                    // 热度 #57 精算师
        '58_vehicle_inspector.php',          // 热度 #58 机动车检测维修专业技术人员职业资格
        '59_heritage_conservator.php',       // 热度 #59 文物保护工程从业资格
        '60_eldercare_specialist.php',       // 热度 #60 养老服务师
        '61_fire_facility_operator.php',     // 热度 #61 消防设施操作员
        '62_special_operations.php',         // 热度 #62 特种作业人员
        '63_security_service.php',           // 热度 #63 安全保护服务人员
        '64_special_equipment_operator.php', // 热度 #64 特种设备安全管理和作业人员
        '65_construction_special_ops.php',   // 热度 #65 建筑施工特种作业人员
        '66_fitness_entertainment.php',      // 热度 #66 健身和娱乐场所服务人员
        '67_emergency_rescue.php',           // 热度 #67 消防和应急救援人员
        '68_aviation_service.php',           // 热度 #68 航空运输服务人员
        '69_road_transport.php',             // 热度 #69 道路运输从业人员
        '70_hazmat_transport.php',           // 热度 #70 危险货物、化学品运输从业人员
        '71_rail_transit_service.php',       // 热度 #71 轨道交通运输服务人员
        '72_welder.php',                     // 热度 #72 焊工
        '73_livestock_breeder.php',          // 热度 #73 家畜繁殖员
    ];

    /**
     * 同一目录项下的细分等级/方向扩展（不与 FILES 一样要求目录项唯一，用于会计初级/中级/高级等多等级目录项）。
     */
    public const EXTRA_FILES = [
        '74_accounting_intermediate.php',    // 会计专业技术资格 · 中级
        '75_accounting_senior.php',          // 会计专业技术资格 · 高级
    ];

    private const TYPES = ['single', 'multiple', 'judge'];

    public function run(): void
    {
        $papers = app(PaperService::class);

        foreach (self::FILES as $file) {
            $this->seedFile($file, $papers);
        }

        foreach (self::EXTRA_FILES as $file) {
            $this->seedFile($file, $papers);
        }

        app(OwnerContext::class)->reset();
    }

    private function seedFile(string $file, PaperService $papers): void
    {
        $path = __DIR__.'/data/exams/'.$file;
        if (! is_file($path)) {
            throw new \RuntimeException("CatalogExamSeeder: 数据文件不存在 [{$file}]");
        }
        $this->seedExam(require $path, $papers, $file);
    }

    private function seedExam(array $data, PaperService $papers, string $file): void
    {
        $examMeta = $data['exam'] ?? [];

        if (Exam::where('name', $examMeta['name'] ?? '')->exists()) {
            return;
        }

        [$track, $seq] = $data['directory'];
        $item = DirectoryItem::where('track', $track)->where('seq', $seq)->first();
        if (! $item) {
            throw new \RuntimeException("CatalogExamSeeder: 目录条目不存在 [{$track}:{$seq}]（{$file}）");
        }

        $exam = Exam::create([
            'name' => $examMeta['name'],
            'category' => $examMeta['category'] ?? '职业资格考试',
            'short_name' => $examMeta['short_name'] ?? null,
            'description' => $examMeta['description'] ?? null,
            'duration_min' => $examMeta['duration_min'] ?? 120,
            'pass_ratio' => $examMeta['pass_ratio'] ?? 0.6,
            'color' => $examMeta['color'] ?? 'vermilion',
            'source' => 'builtin',
            'directory_item_id' => $item->id,
            'syllabus_editions' => $data['syllabus_editions'] ?? null,
        ]);

        foreach ($data['syllabus'] as $ci => $ch) {
            $chapter = Chapter::create([
                'exam_id' => $exam->id,
                'name' => $ch['name'],
                'description' => $ch['description'] ?? null,
                'position' => $ci,
            ]);
            foreach ($ch['kps'] as $ki => $kp) {
                $chapter->kps()->create([
                    'exam_id' => $exam->id,
                    'name' => $kp[0],
                    'summary' => $kp[1],
                    'importance' => $kp[2],
                    'position' => $ki,
                ]);
            }
        }

        $this->seedQuestions($exam, $data['questions'] ?? [], $file);

        // 公开展示卷：重置归属上下文，创建出的试卷不带 user_id / guest_id（公共桶，所有访客可见可练）
        app(OwnerContext::class)->reset();
        foreach ($data['hot_papers'] ?? [] as $spec) {
            $kind = $spec['kind'];
            $counts = $papers->defaultCounts($kind);
            $year = isset($spec['year']) ? (int) $spec['year'] : null;
            $opts = ['difficulty' => 'balanced'];
            if ($year !== null) {
                $opts['year'] = $year;
            }
            $picked = $papers->pickFromBank($exam, $counts, $opts);
            if ($picked->isEmpty()) {
                continue;
            }
            $ordered = $papers->orderQuestions($exam, $picked, $counts);
            $meta = [
                'source' => 'bank',
                'requested_counts' => $counts,
                'showcase' => true,
            ];
            if ($year !== null) {
                $meta['year'] = $year;
            }
            $papers->createPaper($exam, $kind, $ordered, $spec['title'], $spec['minutes'] ?? null, $meta);
        }
    }

    private function seedQuestions(Exam $exam, array $rows, string $file): void
    {
        $chapters = $exam->chapters()->with('kps')->get()->values();

        foreach ($rows as $index => $row) {
            [$chIndex, $kpNames, $type, $difficulty, $stem, $options, $answer, $explanation] = $row;
            $year = isset($row[8]) && $row[8] !== null ? (int) $row[8] : null;
            $no = $index + 1;
            $chapter = $chapters[$chIndex] ?? null;
            if (! $chapter) {
                throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题章节下标越界 [{$chIndex}]");
            }
            if (! in_array($type, self::TYPES, true)) {
                throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题题型不支持 [{$type}]");
            }

            $kpIds = [];
            foreach ($kpNames as $name) {
                $kp = $chapter->kps->firstWhere('name', $name);
                if (! $kp) {
                    throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题知识点不存在 [{$chapter->name} / {$name}]");
                }
                $kpIds[] = $kp->id;
            }

            if ($type === 'judge') {
                $opts = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
            } else {
                if (! is_array($options) || count($options) < 3) {
                    throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题缺少选项");
                }
                $opts = [];
                foreach (array_values($options) as $i => $text) {
                    $opts[] = ['key' => chr(65 + $i), 'text' => $text];
                }
            }

            $keys = array_column($opts, 'key');
            sort($answer);
            if (empty($answer) || array_diff($answer, $keys)) {
                throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题答案不在选项范围内");
            }
            if ($type === 'single' && count($answer) !== 1) {
                throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题单选题答案必须唯一");
            }
            if ($type === 'multiple' && count($answer) < 2) {
                throw new \RuntimeException("CatalogExamSeeder: {$file} 第 {$no} 题多选题至少两个正确选项");
            }

            $question = Question::create([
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
            $question->knowledgePoints()->sync($kpIds);
        }
    }
}
