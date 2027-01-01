<?php

namespace Tests\Feature;

use App\Filament\Pages\AiSettings;
use App\Filament\Resources\DirectoryItems\Pages\EditDirectoryItem;
use App\Filament\Resources\DirectoryItems\Pages\ListDirectoryItems;
use App\Filament\Resources\Questions\Pages\CreateQuestion;
use App\Filament\Resources\Questions\Pages\EditQuestion;
use App\Filament\Resources\Questions\Pages\ListQuestions;
use App\Models\Attempt;
use App\Models\Chapter;
use App\Models\DirectoryItem;
use App\Models\Exam;
use App\Models\KnowledgePoint;
use App\Models\KpState;
use App\Models\Paper;
use App\Models\Question;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/**
 * 管理后台（/admin）功能测试。
 *
 * 注意：本测试使用 DatabaseTransactions，不会清空数据；
 * 需要针对已完成迁移的 PostgreSQL 库运行：
 *   DB_CONNECTION=pgsql DB_DATABASE=zhikao php artisan test --filter=AdminPanelTest
 */
class AdminPanelTest extends \Tests\TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $normal;

    private Exam $exam;

    private Chapter $chapter;

    private KnowledgePoint $kp;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || ! Schema::hasTable('questions')) {
            $this->markTestSkipped('请使用已迁移的 PostgreSQL 库运行本测试（DB_CONNECTION=pgsql）。');
        }

        $this->admin = User::create([
            'name' => '测试管理员',
            'email' => 'admin-test-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => true,
        ]);

        $this->normal = User::create([
            'name' => '普通用户',
            'email' => 'user-test-'.uniqid().'@zhikao.local',
            'password' => 'secret-password',
            'is_admin' => false,
        ]);

        $this->exam = Exam::create([
            'name' => '测试考试 '.uniqid(),
            'category' => '职业资格',
            'duration_min' => 60,
            'pass_ratio' => 0.6,
        ]);

        $this->chapter = Chapter::create([
            'exam_id' => $this->exam->id,
            'name' => '测试章节',
            'position' => 0,
        ]);

        $this->kp = KnowledgePoint::create([
            'exam_id' => $this->exam->id,
            'chapter_id' => $this->chapter->id,
            'name' => '测试知识点',
            'importance' => 3,
            'position' => 0,
        ]);
    }

    public function test_guests_and_non_admins_cannot_access_admin_panel(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');

        $this->actingAs($this->normal)
            ->get('/admin')
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk();
    }

    public function test_admin_pages_render(): void
    {
        $this->actingAs($this->admin);

        foreach ([
            '/admin/exams',
            '/admin/exams/'.$this->exam->id,
            '/admin/chapters',
            '/admin/knowledge-points',
            '/admin/questions',
            '/admin/papers',
            '/admin/attempts',
            '/admin/users',
            '/admin/ai-settings',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_admin_can_create_single_choice_question_with_knowledge_point(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateQuestion::class)
            ->fillForm([
                'exam_id' => $this->exam->id,
                'chapter_id' => $this->chapter->id,
                'type' => 'single',
                'difficulty' => 3,
                'stem' => '以下哪项属于测试题干？',
                'options' => [
                    ['key' => 'a', 'text' => '选项一'],
                    ['key' => 'B', 'text' => '选项二'],
                    ['key' => 'C', 'text' => '选项三'],
                ],
                'answer' => ['B', 'A'],
                'explanation' => '这是解析。',
                'kp_ids' => [$this->kp->id],
                'source' => 'manual',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $question = Question::query()->where('stem', '以下哪项属于测试题干？')->firstOrFail();

        $this->assertSame('single', $question->type);
        $this->assertSame(3, $question->difficulty);
        // 单选只保留第一个答案；选项代号统一大写
        $this->assertSame(['B'], $question->answer);
        $this->assertSame([
            ['key' => 'A', 'text' => '选项一'],
            ['key' => 'B', 'text' => '选项二'],
            ['key' => 'C', 'text' => '选项三'],
        ], $question->options);
        $this->assertSame([$this->kp->id], $question->knowledgePoints()->pluck('knowledge_points.id')->all());
    }

    public function test_admin_can_create_judge_and_short_questions(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateQuestion::class)
            ->fillForm([
                'exam_id' => $this->exam->id,
                'chapter_id' => $this->chapter->id,
                'type' => 'judge',
                'difficulty' => 1,
                'stem' => '判断题：测试是否正确？',
                'answer' => ['B'],
                'source' => 'manual',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $judge = Question::query()->where('stem', '判断题：测试是否正确？')->firstOrFail();
        $this->assertSame([['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']], $judge->options);
        $this->assertSame(['B'], $judge->answer);

        Livewire::test(CreateQuestion::class)
            ->fillForm([
                'exam_id' => $this->exam->id,
                'chapter_id' => $this->chapter->id,
                'type' => 'short',
                'difficulty' => 4,
                'stem' => '简答题：简述测试流程。',
                'reference_answer' => '测试参考答案',
                'explanation' => '测试解析',
                'source' => 'manual',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $short = Question::query()->where('stem', '简答题：简述测试流程。')->firstOrFail();
        $this->assertSame('short', $short->type);
        $this->assertNull($short->options);
        $this->assertSame([], $short->answer);
        $this->assertSame('测试参考答案', $short->reference_answer);
    }

    public function test_admin_can_edit_question_and_sync_knowledge_points(): void
    {
        $this->actingAs($this->admin);

        $question = Question::create([
            'exam_id' => $this->exam->id,
            'chapter_id' => $this->chapter->id,
            'type' => 'single',
            'difficulty' => 2,
            'stem' => '待编辑题干',
            'options' => [['key' => 'A', 'text' => '甲'], ['key' => 'B', 'text' => '乙']],
            'answer' => ['A'],
            'source' => 'manual',
        ]);

        $kp2 = KnowledgePoint::create([
            'exam_id' => $this->exam->id,
            'chapter_id' => $this->chapter->id,
            'name' => '测试知识点二',
            'importance' => 2,
            'position' => 1,
        ]);

        Livewire::test(EditQuestion::class, ['record' => $question->getRouteKey()])
            ->assertFormSet(['stem' => '待编辑题干', 'kp_ids' => []])
            ->fillForm([
                'type' => 'multiple',
                'stem' => '编辑后的多选题',
                'options' => [
                    ['key' => 'A', 'text' => '甲'],
                    ['key' => 'B', 'text' => '乙'],
                    ['key' => 'C', 'text' => '丙'],
                ],
                'answer' => ['C', 'A'],
                'explanation' => '新解析',
                'kp_ids' => [$this->kp->id, $kp2->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $question->refresh();
        $this->assertSame('multiple', $question->type);
        $this->assertSame('编辑后的多选题', $question->stem);
        $this->assertSame(['A', 'C'], $question->answer);
        $this->assertEqualsCanonicalizing(
            [$this->kp->id, $kp2->id],
            $question->knowledgePoints()->pluck('knowledge_points.id')->all(),
        );
    }

    public function test_import_json_action_imports_valid_questions_and_reports_errors(): void
    {
        $this->actingAs($this->admin);

        $payload = json_encode([
            [
                'type' => 'single',
                'stem' => '导入单选题',
                'options' => ['甲', '乙', '丙'],
                'answer' => 'B',
                'explanation' => '解析',
                'difficulty' => 2,
                'kp_names' => ['测试知识点'],
            ],
            [
                'type' => 'judge',
                'stem' => '导入判断题',
                'answer' => '正确',
                'chapter' => '测试章节',
            ],
            [
                'type' => 'multiple',
                'stem' => '导入多选题',
                'options' => [['key' => 'A', 'text' => 'a'], ['key' => 'B', 'text' => 'b'], ['key' => 'C', 'text' => 'c']],
                'answer' => ['A', 'C'],
                'kp_names' => ['测试知识点'],
            ],
            [
                'type' => 'single',
                'stem' => '',
            ],
        ], JSON_UNESCAPED_UNICODE);

        Livewire::test(ListQuestions::class)
            ->callAction('importJson', data: [
                'exam_id' => $this->exam->id,
                'chapter_id' => $this->chapter->id,
                'payload' => $payload,
            ])
            ->assertNotified('导入完成');

        $single = Question::query()->where('stem', '导入单选题')->firstOrFail();
        $this->assertSame('single', $single->type);
        $this->assertSame(['B'], $single->answer);
        $this->assertSame('import', $single->source);
        $this->assertSame([$this->kp->id], $single->knowledgePoints()->pluck('knowledge_points.id')->all());

        $judge = Question::query()->where('stem', '导入判断题')->firstOrFail();
        $this->assertSame('judge', $judge->type);
        $this->assertSame(['A'], $judge->answer);

        $multiple = Question::query()->where('stem', '导入多选题')->firstOrFail();
        $this->assertSame('multiple', $multiple->type);
        $this->assertSame(['A', 'C'], $multiple->answer);

        // 第 4 题缺少题干被跳过
        $this->assertSame(3, Question::query()->where('exam_id', $this->exam->id)->count());
    }

    public function test_ai_settings_page_saves_config_for_api_and_panel(): void
    {
        $this->actingAs($this->admin);

        Setting::query()->where('key', 'ai')->delete();

        Livewire::test(AiSettings::class)
            ->fillForm([
                'provider' => 'deepseek',
                'base_url' => 'https://api.deepseek.com/v1/',
                'model' => 'deepseek-chat',
                'api_key' => 'sk-test-1234567890',
                'temperature' => 0.4,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('AI 配置已保存');

        $saved = Setting::getValue('ai');
        $this->assertSame('deepseek', $saved['provider']);
        $this->assertSame('https://api.deepseek.com/v1', $saved['base_url']);
        $this->assertSame('deepseek-chat', $saved['model']);
        $this->assertSame('sk-test-1234567890', $saved['api_key']);
        $this->assertSame(0.4, (float) $saved['temperature']);

        // 前台 API 读取到同一份配置，但不会下发明文 Key
        $this->getJson('/api/settings/ai')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('model', 'deepseek-chat')
            ->assertJsonMissingPath('api_key');

        // 留空 API Key 再次保存时沿用旧 Key
        Livewire::test(AiSettings::class)
            ->fillForm([
                'provider' => 'deepseek',
                'base_url' => 'https://api.deepseek.com/v1',
                'model' => 'deepseek-reasoner',
                'api_key' => '',
                'temperature' => 0.5,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = Setting::getValue('ai');
        $this->assertSame('deepseek-reasoner', $saved['model']);
        $this->assertSame('sk-test-1234567890', $saved['api_key']);
    }

    public function test_attempt_infolist_renders_answer_details(): void
    {
        $this->actingAs($this->admin);

        $question = Question::create([
            'exam_id' => $this->exam->id,
            'chapter_id' => $this->chapter->id,
            'type' => 'single',
            'difficulty' => 2,
            'stem' => '作答明细测试题',
            'options' => [['key' => 'A', 'text' => '甲'], ['key' => 'B', 'text' => '乙']],
            'answer' => ['A'],
            'source' => 'manual',
        ]);

        $paper = Paper::create([
            'exam_id' => $this->exam->id,
            'kind' => 'standard',
            'title' => '测试试卷',
            'question_ids' => [$question->id],
            'score_rule' => ['single' => 2],
            'total_score' => 2,
            'duration_min' => 10,
            'status' => 'ready',
        ]);

        $attempt = Attempt::create([
            'exam_id' => $this->exam->id,
            'paper_id' => $paper->id,
            'status' => 'submitted',
            'score' => 0,
            'total_score' => 2,
            'correct_count' => 0,
            'wrong_count' => 1,
            'answers' => [
                $question->id => ['answer' => ['B'], 'is_correct' => false, 'answered' => true, 'time_sec' => 12, 'error_type' => 'concept'],
            ],
            'analysis' => ['headline' => '测试结论', 'weak_points' => [], 'suggestions' => []],
            'started_at' => now()->subMinutes(5),
            'submitted_at' => now(),
        ]);

        $this->get('/admin/attempts/'.$attempt->id)
            ->assertOk()
            ->assertSee('作答明细测试题')
            ->assertSee('概念不清')
            ->assertSee('测试结论');
    }

    public function test_admin_can_list_and_edit_directory_items_and_bind_exam(): void
    {
        if (DirectoryItem::count() === 0) {
            $this->markTestSkipped('职业目录未初始化，请先执行 php artisan db:seed --class=DirectorySeeder');
        }

        $item = DirectoryItem::where('track', DirectoryItem::TRACK_TECH)->where('seq', 14)->firstOrFail(); // 建造师
        $this->actingAs($this->admin);

        // 列表页可按大类、名称检索到目录条目，并显示已上线考试数量
        Livewire::test(ListDirectoryItems::class)
            ->assertOk()
            ->filterTable('track', DirectoryItem::TRACK_TECH)
            ->searchTable('建造师')
            ->assertCanSeeTableRecords([$item]);

        $this->get('/admin/directory-items')->assertOk()->assertSee('国家职业目录');

        // 编辑页可保存备注与实施部门，以及热度排名
        Livewire::test(EditDirectoryItem::class, ['record' => $item->getKey()])
            ->fillForm([
                'department' => '住房城乡建设部、人力资源社会保障部',
                'note' => '测试备注：一级、二级建造师',
                'popularity' => 4,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('测试备注：一级、二级建造师', $item->fresh()->note);
        $this->assertSame(4, $item->fresh()->popularity);

        // 把考试关联到目录条目后，首页接口会把该项标记为已上线（该条目可能已有内置上线考试）
        $this->exam->update(['directory_item_id' => $item->id]);

        $res = $this->getJson('/api/home')->assertOk();
        $items = collect($res->json('directory.tracks'))->flatMap(fn ($t) => $t['types'])->flatMap(fn ($ty) => $ty['items']);
        $linked = $items->firstWhere('id', $item['id']);
        $this->assertNotNull($linked['exam']);
        $linkedIds = array_column($linked['exams'], 'id');
        $this->assertContains($this->exam->id, $linkedIds);
        $this->assertContains($item->id, array_column($linked['exams'], 'directory_item_id'));
        $this->assertSame($item->id, $linked['exam']['directory_item_id']);
    }
}
