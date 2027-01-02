# 进度记录

## 2026-12-31

### 已完成

**后端（apps/api，Laravel 13 + PostgreSQL）**
- 表结构、模型、服务、控制器、路由、异常映射全部完成。
- 种子：内置考试「系统集成项目管理工程师」（软考中级）23 章 74 知识点 71 题；演示数据见下方「演示数据」。
- API 冒烟通过：health、home、exams CRUD、reset-progress、dashboard、mastery、review、papers 组卷（chapter / review / mistake / mock / standard / targeted / diagnostic）、start、progress、submit、report、settings/ai、export。

**管理后台（Filament 5，/admin）**
- `filament/filament ^5.0`；`AdminPanelProvider`（path `admin`、品牌「知考管理后台」、Rose/Stone、导航组 题库管理/试卷与作答/系统、`AccountWidget` + 自动发现 Widgets）。
- `users.is_admin` 迁移 + `User implements FilamentUser`（仅 `is_admin === true` 可访问）；`AdminUserSeeder`：`admin@zhikao.local / zhikao123456`（env `ADMIN_EMAIL`/`ADMIN_PASSWORD`）。
- 资源：`Exams`（+`ChaptersRelationManager`、`PapersRelationManager`）、`Chapters`、`KnowledgePoints`、`Questions`（`QuestionForm`/`QuestionInfolist`/`QuestionsTable`/`ListQuestions` 含 `importJson` 批量导入）、`Papers`（只读 View/List + `PaperInfolist`）、`Attempts`（`AttemptInfolist` 逐题明细）、`Users`；Support：`Options`/`QuestionPayload`/`QuestionImporter`。
- 自定义页 `Pages/AiSettings`（表单保存 `settings.ai`、key 留空沿用旧值、测试连接、状态行）；`GET /api/settings/ai` 只返回非敏感字段且不回传明文 key。
- Widgets：`OverviewStats`、`AttemptTrendChart`、`MasteryDistribution`、`RecentAttempts`；四个 Widget 与两个 RelationManager 均 `$isLazyLoaded = false` 服务端直出。
- 测试：`tests/Feature/AdminPanelTest.php` 8 passed（82 assertions）+ `tests/Feature/UserHomeApiTest.php` 2 passed；命令见 AGENTS.md（连接 zhikao 库 + `DatabaseTransactions` 回滚，因 zhikao 角色无 createdb 权限）。

**前台重构（apps/web，Next.js 16 App Router）**
- 路由拆分为「公开首页 `/`（Landing，无侧栏）→ 个人中心 `/center/*`（Shell 侧栏）」：
  - `/`：顶部导航（`#exams`/`#papers` 锚点 + 个人中心 + 主题切换）、hero 统计、考试类型网格（开始学习 → 设当前考试 → `/center`）、热门试卷网格（开始考试/继续作答/再考一次/查看报告）。
  - `/center`（Home 学习台）、`/center/study`（Study 学习教材·新增）、`/center/mock`（Mock 模拟考试·新增）、`/center/mastery`、`/center/review`、`/center/mistakes`、`/center/report/[attemptId]`；`/run/[attemptId]` 全屏做题。
  - 删除：`(shell)/*` 路由组、旧视图 `Exams/ExamDetail/Papers/Settings`、`OutlineCreator`、`lib/clipboard`、`app/(shell)/settings` 等；旧路由 `/exams` `/papers` `/settings` 返回 404。
- `Shell.tsx`：侧栏只保留 个人中心 / 学习教材 / 掌握地图 / 间隔复习 / 模拟考试 / 错题本 + 底部「回到首页」；brand 回 `/`；移动端底部导航 5 项。
- 去 AI 配置与手动组卷：前台所有组卷固定 `source:'hybrid'`；移除提示词三模式 UI、AI 配置页、考试与考纲管理、手动组卷面板；报告页仅在 `aiConfigured` 时显示「AI 一键诊断/重新生成」，否则显示「AI 深度诊断暂未开启…」说明。
- 学习教材：`GET /api/exams/{id}` 章节/知识点要点 + 重要度 + 掌握度；目录 sticky + 搜索、章节折叠（默认第一章）；「练这一章」「练这个知识点」一键动态组卷并进入作答页。
- 模拟考试：4 模板卡（mock/standard/targeted/diagnostic）一键 `{kind, source:'hybrid'}` 组卷开考；试卷记录列表（状态 pill、报告、开始/继续/再做一次、删除确认）。
- 后端新增 `GET /api/home`（`HomeController`）：`{exams, hot_papers, stats}`，热门试卷限定 `mock/standard/diagnostic` 按已提交作答数降序取 6；`PaperController::createPaper` hybrid 未配置 AI 静默降级纯题库（`fresh` 才报友好错误），AI 调用失败保留题库部分。
- `DemoActivitySeeder` 新增未作答全真模拟卷「全真模拟卷 · 考前冲刺」（mock，40 题/80 分/50 分钟），首页热门试卷可见新卷。
- 前端类型/接口：`types.ts` 增 `HotPaper`/`HomeData`；`hooks.ts` 增 `useHome()`；`Icon.tsx` 增 `user`；`app/layout.tsx` metadata 改「知考 · 智能备考」。

### 演示数据（`migrate:fresh --seed` 后）
- 考试 1「系统集成项目管理工程师」：23 章 74 知识点 71 题。
- 试卷：1 诊断卷（20 题，已提交）、2 靶向示例（9 题，已提交）、3 标准示例（30 题，已提交）、4 全真模拟卷 · 考前冲刺（40 题，未作答，新卷）、5 靶向强化卷 · 待完成（12 题，进行中 attempt：已答 5/12、标记 1 题）。
- 首页 `hot_papers`：3 标准（1 次作答）、1 诊断（1 次作答）、4 模拟（新卷）；掌握度约 26.6%，到期复习约 22，待攻克错题约 17（随机抽题略有波动）。
- 管理员：`admin@zhikao.local / zhikao123456`。

### 已验证 / 已修复
- `npx tsc --noEmit` 通过；`next build` 通过（7 静态路由 `/ /center /center/mastery /center/mistakes /center/mock /center/review /center/study` + 2 动态 `/center/report/[attemptId] /run/[attemptId]`）。
- Next dev 热更新不识别路由目录删改：删改 `src/app` 路由后需 `rm -rf .next` 再 build/重启 dev；旧 `.next/types` 残留会导致 tsc 报旧模块缺失。
- 浏览器端到端验证：首页 →「开始学习」→ `/center`；学习教材「练这个知识点」→ `/run/{id}`；模拟考试「开始靶向强化卷」→ `/run/{id}`（hybrid 降级成功）；个人中心/模拟考试/报告页/后台仪表板截图正常；移动端首页修复横向溢出（720px 媒体查询）。
- 修复：HomeController 缺 `use App\Http\Controllers\Controller`；Study 搜索框被纵向 flex 拉伸（`.study-search{width:100%;min-width:0;flex:none}`）；`AdminPanelTest` setUp 顺序与 Paper 无 `counts` 列；`createdb` 权限不足改用事务回滚。
- 报告页在无头浏览器首次加载偶发空白，等待后正常（疑 Next dev 首次编译，未确认是代码问题）。

### 已知事项
- 服务：Laravel `php artisan serve --host=127.0.0.1 --port=8000`、Next `next dev -H 127.0.0.1 -p 3000`（根目录 `npm run dev` 一键启动）。
- 当前未配置 AI Key（`/api/settings/ai` configured=false）；后台配置后前台自动启用 AI 补题与 AI 深度诊断。
- 沙箱环境下 Next 删除 `.next` 可能触发 safe-delete EISDIR；遇到时先 `rm -rf .next` 再 build。

### 2026-12-31 晚 · 前端交互、流程与风格优化（第二轮）
- 后端：`DashboardController` 的 `today` 增加 `kinds`（今日已提交卷型）与 `accuracy`；`types.ts` 同步 `DashboardData.today`。
- 首页 Landing：单考试时用宽幅 `ExamFeatureCard`（`.exam-feature`）；hero 主按钮按 localStorage 的 `examId` 显示「继续学习 · 短名」；热门试卷沿用。
- 个人中心 Home：hero 标题改「今天，先点亮哪一处？」；今日计划按 `today.kinds` 正确判断完成态（完成后按钮变 ghost：再练一组 / 再复习一组 / 继续重做错题），标题右侧显示「已完成 n/3 项 · 今日题数 · 正确率」+ 三段 `plan-steps`；薄弱知识点每行加「练」按钮直接针对该 kp 动态组卷开练。
- 学习教材 Study：掌握度筛选 chips（带计数）+ 搜索叠加、命中自动展开、`filter-note` 可一键清除；「展开全部 / 收起全部」；章节头平均掌握度进度条；目录状态点 + `IntersectionObserver` 滚动高亮。
- 模拟考试 Mock：按 `mastery_avg` 推荐模板（<30 诊断 / <65 靶向 / 其余 mock）并展示推荐理由；试卷记录按 作答中 → 未作答 → 已提交 排序；状态 pill 区分 通过 / 未通过 分数与作答中进度条；时间用相对时间；删除按钮 hover 才显形；删除后同时刷新 papers/home/dashboard。
- 做题页 Runner：交卷确认弹窗列出未答题号可点击跳转、标记题数量提示；新增 `F` 标记与 `Esc` 收起答题卡；顶栏显示「已自动保存 HH:MM」；≤640px 精简顶栏（隐藏试卷标题）、≤430px 答题卡按钮只留图标与进度。
- 掌握地图 Mastery：每张知识点卡片新增「练这个知识点」按钮；报告页 Report：逐题解析无错题但有未答时默认显示「未答」。
- 风格：Shell 侧栏去掉仅一项的「我的」分组标题（个人中心独立成项）；新增样式块「2026-12-31 交互与风格优化」（`.exam-feature*`、`.plan-steps`、`.weak-row/.weak-practice`、`.study-toolbar/.filter-chip/.toc-dot/.study-chapter-bar`、`.mock-card.is-rec/.mock-paper.is-active/.mock-paper-progress`、`.confirm-jump*/.runner-saved`、`.kp-card-actions` 及 1024/720/640/430 响应式）。
- 验证：`npx tsc --noEmit` 通过；后端 `AdminPanelTest` + `UserHomeApiTest` 10 passed（126 assertions）；CDP 交互验证（交卷弹窗 9 个未答 chip → 点「3」跳到第 3/9 题、F 键标记生效、教材「未学习」筛选命中 19 章 24 个知识点并可清除）；截图复查浅色/深色桌面与真实 390px 移动端（首页、个人中心、教材、模考、做题页）。
- 备注：无头 Edge `--window-size` 最小约 492px，390px 截图需用 CDP `Emulation.setDeviceMetricsOverride`（脚本 `/tmp/shot.mjs`）；当前演示库里有测试留下的进行中 attempt（#6，0/9 已答）与 mock 卷 4/80 作答记录。

### 2026-12-31 深夜 · 国家职业资格目录全量分类上线
- 数据：新增迁移 `2026_12_31_230000_create_directory_items_table.php`（`directory_items` 表 + `exams.directory_item_id` 可空外键）；模型 `DirectoryItem`（TRACKS tech/skill、TYPES admission/evaluation）；`DirectorySeeder::ITEMS` 写入《国家职业资格目录（2021年版）》全量 73 项（专业技术 60 = 准入 33 + 水平评价 27，水平评价含 2026 年新纳入的养老服务师；技能人员 13 = 准入 12 + 水平评价 1「消防和应急救援人员」），含实施部门、子项、备注；`DatabaseSeeder` 先调用 `DirectorySeeder`；`DemoExamSeeder` 把软考中级挂到第 36 项「计算机技术与软件专业技术资格」。
- 接口：`App\Support\Directory::payload()` 组装 `{edition, note, stats:{total,tech,skill,admission,evaluation,online}, tracks:[{key,name,count,types:[{key,name,count,items:[{...,exam,exams}]}]}]}`；`GET /api/home` 新增 `directory` 字段，并新增 `GET /api/directory`；`Presenter::examSummary` 增 `directory_item_id`。
- 前台首页 Landing：「考试类型」改为「开放学习（已上线考试宽幅卡）+ 考试分类（目录浏览器）+ 热门试卷」。目录浏览器支持大类分段（全部 73 / 专业技术人员 60 / 技能人员 13）、资格类别胶囊（按当前大类动态计数）、关键词搜索（名称/部门/子项/备注）、命中结果条与清除筛选；条目卡片已上线高亮 + 掌握度环 + 考试名，点击进 `/center`；未上线显示「筹备中」，点击弹 `DirectoryDetailModal`（实施部门 / 子项 / 备注 / 题库与课程筹备中 / 先学已上线的…）。hero 统计改为 73 项职业资格；导航新增 考试分类（`#directory`）与 开放学习（`#exams`），≤720px 隐藏次要锚点。
- 样式：globals.css 末尾新增「2026-12-31 晚 · 国家职业资格目录」块（`.dir-*` 全套，浅/深主题变量、720px 单列 + 统计 2×2）。
- 管理后台：新增 `DirectoryItems` 资源（`DirectoryItemResource` 只读列表 + 编辑，`canCreate=false`，无删除；表格按大类/资格类别筛选、搜索名称，`exams_count` 标已上线考试数）；`ExamForm` 新增「对应国家职业资格」`directory_item_id` 下拉，`ExamInfolist` / `ExamsTable` 展示所属目录项。
- 验证：`migrate:fresh --seed` 后 `/api/home` directory.stats = {total:73, tech:60, skill:13, admission:45, evaluation:28, online:1}，热门试卷 3 份；`npx tsc --noEmit` 与 `next build` 通过；后端 `AdminPanelTest` 9 + `UserHomeApiTest` 3 = 12 passed（478 assertions）；CDP 交互验证（初始 73 项/1 在线、技能人员 13 项含 1 项水平评价类、搜索「建造」命中建造师并弹出详情、无结果空态与清除、点已上线项进入 `/center`）；截图复查桌面浅色/深色与真实 390px 移动端（无横向溢出）。文档已同步 AGENTS.md / README.md。

### 2027-01-01 凌晨 · 账号体系（游客体验 + 邮箱注册登录 + 自动合并）
- 背景：前台原先按单机单用户设计（数据无归属、接口无鉴权、仅 admin 账号），用户确认「游客可体验；邮箱 + 密码；匿名数据记在本浏览器，推荐登录后保存做题历史」。
- 后端认证：安装 `laravel/sanctum ^4.5`（`personal_access_tokens` 迁移）；`User` 加 `HasApiTokens`；`AuthController`：`POST /api/auth/register`（`name? / email / password_confirmation / guest_id?` → 201 `{token,user,merged}`）、`POST /api/auth/login`（`email / password / guest_id?` → `{token,user,merged}`，失败中文校验消息「邮箱或密码不正确。」）、`POST /api/auth/logout`（只删当前 bearer）、`GET /api/auth/me`（无 token 返回 `{user:null}`）、`GET /api/auth/guest-summary`（`{attempts,papers,mistakes,kps,last_attempt_at}`）；注册/登录 `throttle:60,1`；`routes/api.php` 5 条 `/auth/*`。
- 数据归属 Owner 模型：迁移 `2026_12_31_235000_add_owner_to_learning_tables.php` 给 `attempts / papers / mistakes / kp_states` 加可空 `user_id`（nullOnDelete）+ `guest_id` 与复合索引；`mistakes(exam_id,question_id)`、`kp_states(exam_id,knowledge_point_id)` 唯一约束改为按归属者的部分唯一索引（`WHERE user_id IS NOT NULL` / `WHERE guest_id IS NOT NULL`）。`App\Support\OwnerContext`（单例：`set / actingAs / actingAsGuest / reset / attributes`）、`App\Support\Owner`（`scope` 支持 Builder|Relation、`apply / owns / ensure`）、中间件 `ResolveOwner`（api 组追加：Bearer → Sanctum token → User；否则 `X-Guest-Id` 头 `/^[A-Za-z0-9\-_]{8,64}$/`；写 `owner_token` 属性与 user resolver）。
- 全链路归属化：`AttemptService / MasteryService / TargetingService / GradingService / PaperService / AiAnalysisService`；`AttemptController`（show/progress/submit/aiAnalysis `Owner::ensure`）、`PaperController`（index = 自己组过的卷 ∪ 自己作答过的公开卷；destroy 仅所有者；contextFor/createMistakePaper 错题按归属者）、`DashboardController / MasteryController / MistakeController（update/destroy ensure）/ ReviewController / ExamController::resetProgress / SettingsController::export / Presenter`；`HomeController` 热门卷只取 `meta.showcase === true`，`hot_papers.latest_submitted / active_attempt` 按当前归属者计算，`exams[].mastery_avg / attempts_count` 按归属者计算；`PaperSummary` 新增 `is_owner`。
- 游客合并：`App\Services\Learning\GuestMergeService::merge($userId, $guestId)`（事务）——attempts 改归属（同一试卷账号已有 in_progress 时删除游客那份与空壳卷）；papers 随之改归属、空壳删除；mistakes 同题累加 `wrong_count`、合并并按时间保留最近 10 条 `history`、取较新 `last_wrong_at`、双方都 mastered 才 mastered 否则 open；kp_states 合并 `recent`（按 t 取 24）、attempts/correct 相加、correct_streak 按合并后末尾连续正确数、`computeMastery(recent)` 重算并 `level()`、srs 取 `last_practiced_at` 较新的一份。
- 演示数据：`DemoUserSeeder`（`demo@zhikao.local / zhikao123456`，昵称「演示考生」，env `DEMO_EMAIL/DEMO_PASSWORD`）；`DemoActivitySeeder` 改为 `OwnerContext::actingAs($demo)` 把全部演示作答/试卷/错题/掌握度归属该账号（结束 `reset()`），三张展示卷 meta 加 `showcase => true`；`DatabaseSeeder` 顺序 `DirectorySeeder, DemoUserSeeder, DemoExamSeeder, DemoActivitySeeder, AdminUserSeeder`。匿名与新注册账号为干净起点。
- 后台：`AttemptsTable` 新增「作答者」列（用户昵称 / `游客 xxxxxxxx` / 公共）、`AttemptInfolist` 新增作答者 TextEntry（昵称 · 邮箱 / 游客（本浏览器匿名）/ 公共）。
- 测试：新增 `tests/Feature/AuthApiTest.php` 5 tests（注册/登录/登出/me、访客间与登录用户隔离、guest-summary 与注册合并、登录合并进已有账号含错题累加与掌握度重算、进行中作答冲突保留账号那份）；`UserHomeApiTest` 新增第 4 个测试（热门卷仅 showcase、访客作答公开卷后进入其试卷记录且 `is_owner=false` 不可删、他人私有卷不混入、无身份访客看不到）。合计 18 passed（642 assertions）。
- 前端：`/login`、`/register` → `views/Auth.tsx`（宣纸风左介绍右表单：4 条登录收益、游客数据合并提示 `auth-merge-note`、可选昵称/邮箱/密码/确认密码、前端校验、演示账号一键填入、`先以游客身份体验`、`?next=` 安全回跳）；`api.ts` 自动附带 `X-Guest-Id` 与 `Authorization: Bearer`、401 自动 `clearAuth()` 降级游客；`store.ts` 增 `token/user/setAuth/setUser/clearAuth`；`hooks.ts` 增 `useAuth()`（Providers 顶层调用）与 `useGuestSummary(enabled)`；`Shell` 侧栏底部账号卡（已登录头像+昵称+邮箱+退出 / 游客提示+「登录 / 注册」按钮）与移动端头像菜单；`Landing` 顶栏登录按钮 + hero 下游客说明；`Home` 顶部 `guest-bar` 游客提示（含已有作答数）；`Report` 底部 `guest-save`「登录并保存」；`Mock` 公开卷不显示删除按钮；styles 末尾新增「2026-12-31 · 账号体系」样式块（`.auth-* / .side-user* / .side-guest* / .mobile-user* / .guest-bar / .guest-save / .landing-avatar / .landing-guest-note` + 960/720 响应式）。
- 验证：`npx tsc --noEmit`、`next build` 通过；重启 Next dev；CDP 端到端（游客首页/个人中心提示 → 模考 40 题交卷 → 报告 14/80 → 「登录并保存」到登录页显示合并提示 → 注册「考生小林」密码不一致校验 → 注册成功回报告、侧栏显示用户、游客提示消失、分数保留、`/center` 掌握度 11% 连续 1 天 → 退出 → 演示账号登录看到 5 份试卷与进行中 5/13）；截图复查登录/注册页浅色、深色、390px 移动端与首页/个人中心游客态；最后 `migrate:fresh --seed` 恢复干净演示数据。
- 文档同步：`README.md`（账号与学习记录、演示账号、后台作答者、Sanctum、测试命令）、`AGENTS.md`、`.agent/conventions.md`。

### 2027-01-01 凌晨 · 按热门程度依次上线筹备中的考试分类
- 需求：「按照热门程度，依次完善筹备中的考试分类」——把首页目录里「筹备中」的职业资格按报考热度逐项上线为可学习考试（考纲 / 知识点 / 题库 / 展示卷）。
- 热度排名：迁移 `2027_01_01_000000_add_popularity_to_directory_items_table.php`（`directory_items.popularity` smallint 可空 + 索引）；`DirectorySeeder::POPULARITY`（`"track:seq"` 顺序即排名，覆盖全部 73 项：前 10 即本批上线的 10 项——1 教师资格、2 法律职业资格、3 注册会计师、4 建造师、5 护士执业资格、6 医生资格、7 执业药师、8 会计专业技术资格、9 经济专业技术资格、10 社会工作者职业资格；11 监理工程师、12 造价工程师、13 注册安全工程师、14 注册消防工程师、15 注册建筑师 …；软考中级 38）；`DirectoryItem` casts；后台 `DirectoryItemsTable` 新增热度列（`#N`，前 10 danger + 「热门」）与 `DirectoryItemForm` 热度输入；`Directory::HOT_LIMIT = 10`，`/api/directory` 与 `/api/home.directory` 每项新增 `popularity / is_hot`。
- 批量上线：新增 `CatalogExamSeeder` + `database/seeders/data/exams/` 10 个数据文件（01 教资 / 02 法考 / 03 CPA / 04 建造师 / 06 护士 / 07 执业医师 / 10 执业药师 / 05 初级会计 / 09 经济师 / 08 社工），`FILES` 顺序与热度 1..10 完全一致；每场 6 章、19~24 个知识点（全部有题覆盖）、36~48 道带解析题目；每题严格校验章节 / 知识点 / 题型 / 选项 / 答案；每场生成 2 张公共 `showcase` 展示卷（diagnostic 20 题 40 分 25 分钟、standard 30 题 60 分 45 分钟）；`DatabaseSeeder` 在 `DemoActivitySeeder` 后、`AdminUserSeeder` 前调用。上线后共 11 场考试 / 291 知识点 / 480 题 / 25 张试卷；目录热度前 10 全部为「已上线」，第 11 名起为「筹备中」。
- 接口适配：`HomeController::show` 与 `ExamController::index` 对 exams `leftJoin directory_items` 按 `popularity IS NULL, popularity, exams.id` 排序；首页热门试卷先取全部 `showcase` 卷（limit 120），按 `exam_id` 分组每场留最新一张，再按考试热度取 6（`hot_papers` 首页当前 6 张来自教资 / 法考 / CPA / 建造师 / 护士 / 执业医师，均 `is_owner=false`）；`PaperController::index` 在「自己的卷 + 作答过的公开卷」之外追加官方公开展示卷（公共桶、`meta.showcase`，`is_owner=false`），合并按 id 倒序取 80；`Presenter::paperSummary` 的 `is_owner` 对展示卷恒为 false；`PaperController::destroy` 展示卷返回 403 不可删。
- 前台：`Landing.tsx` 目录新增「目录顺序 / 热门程度」排序切换（`sortBy`，结果条常显说明 + 排序分段按钮），`DirectoryCard` 前 10 标 🔥「热门」徽章，`DirectoryDetailModal` 增加「🔥 热度榜第 N 位」与筹备中优先上线文案；首页 11 张开放学习卡按热度排序；`Mock.tsx` 官方展示卷带「官方」徽章（不可删），试卷记录副标题说明官方卷可直接作答；`types.ts` 同步 `popularity / is_hot`；`globals.css` 末尾新增「2027-01-01 · 热门程度排序与考试分类上线」样式块（`.dir-result-actions / .dir-sort* / .dir-item-top-left / .dir-hot` + 720px 适配）。
- 测试：`AdminPanelTest` 目录绑定断言适配多考试（编辑热度 + `exams` 含新建考试）；`UserHomeApiTest` 匿名访客试卷列表断言改为「可见官方展示卷且 `is_owner=false`、不含他人私有卷」；新增 `CatalogExamProfilesTest` 4 tests（73 项热度连续且前 10 热门正确、10 场上线考试 6 章 / ≥15 知识点 / ≥30 题 / 每章每知识点均有题 / 选项答案解析合法 / 2 张展示卷标题题量一致、首页与考试列表按热度排序且 6 张热门卷分属不同考试按热度、匿名访客开考展示卷不下发答案且全对交卷满分 / 另一访客看不到作答）。合计 `AdminPanelTest|UserHomeApiTest|AuthApiTest|CatalogExamProfilesTest` 22 passed（7122 assertions）。
- 验证：`migrate:fresh --seed` 成功；`npx tsc --noEmit`、`next build` 通过；CDP 验证（初始目录顺序 → 切「热门程度」后 教师资格 / 法律职业资格 / 注册会计师 / 建造师 / 护士 / 医生 / 执业药师 / 初级会计 / 经济师 / 社工 依次在前且 10 个热门徽章全部为已上线；点第 11 名监理工程师弹窗显示「热度榜第 11 位 · 该职业资格报考热度排名第 11 位。考纲、知识点与题库正按热度顺序陆续上线…」；`/center/mock` 默认教资显示 2 张官方展示卷带「官方」徽章且无删除按钮；390px 移动端无横向溢出；浅 / 深色截图复查）。截图在 `.workbuddy/shots/`。
- 文档同步：`README.md`、`AGENTS.md`、`.agent/conventions.md`。
- 后续：按热度继续追加第 11 名起（监理工程师 tech:11、造价工程师 tech:13、注册安全工程师 tech:24、注册消防工程师 tech:25、注册建筑师 tech:10 …），只需新增数据文件并插入 `CatalogExamSeeder::FILES`。

### 2027-01-01 上午 · 按热度上线第二批考试（#11~#20）
- 需求延续：「把第 11 名起的考试也上线」——本批上线热度 #11~#20 共 10 场，上线总数达 21 场（含软考中级）。
- 新增 10 份数据文件（`database/seeders/data/exams/`）：`11_supervisor.php` 监理工程师（#11，42 题）、`12_cost_engineer.php` 造价工程师（#12，39 题）、`13_safety_engineer.php` 注册安全工程师（#13，42 题）、`14_fire_engineer.php` 注册消防工程师（#14，41 题）、`15_architect.php` 注册建筑师（#15，39 题）、`16_real_estate_appraiser.php` 房地产估价师（#16，38 题）、`17_urban_planner.php` 注册城乡规划师（#17，38 题）、`18_patent_agent.php` 专利代理师（#18，39 题）、`19_tour_guide.php` 导游资格（#19，42 题）、`20_performance_broker.php` 演出经纪人员资格（#20，41 题）；每场 6 章大纲、18~19 个知识点（全部有题覆盖）、含解析题目，2 张公开展示卷（摸底诊断卷 / 标准模拟卷）。
- `CatalogExamSeeder::FILES` 修正前 10 项注释（05 会计 #8、09 经济师 #9、08 社工 #10）并按热度顺序追加 11~20；`DatabaseSeeder` 顺序不变。
- 数据规模：21 场考试 / 472 知识点 / 881 题 / 45 张试卷（其中 43 张 showcase 卷）；首页 6 张热门卷仍为热度前 6 场考试的标准模拟卷；目录 `online = 21`。
- 校验：离线校验 20 份数据文件的章节/知识点归属、答案范围、单选/多选规则、热度递增与每知识点有题；`migrate:fresh --seed` 成功；`AdminPanelTest|UserHomeApiTest|AuthApiTest|CatalogExamProfilesTest` 22 passed（13139 assertions）。
- 端到端（无头 Chromium + CDP）：首页 `.exam-grid` 21 张考试卡按热度排序；目录已上线条目 21 个、热门徽章 10 个；切「热门程度」后前 10 为热门项、其后为监理 → 造价 → 注安 → 一消 → 建筑师 → 估价师 → 规划师 → 专利代理 → 导游 → 演出经纪；点击「监理工程师 · 开始学习」写入 `zk-exam-id=12` 并进入 `/center`；`/center/mock` 显示 2 张官方展示卷（带「官方」徽章、无删除按钮）；390px 移动端无横向溢出。截图在 `.workbuddy/shots/b2-*.png`。
- 文档同步：`README.md`、`AGENTS.md` 中的上线数量与清单更新。
- 剩余：热度 #21~#73 共 52 项（船员资格、执业兽医、注册验船师、新闻记者、播音员主持人、注册测绘师、注册核安全工程师、注册计量师、特种设备检验检测人员、勘察设计注册工程师、拍卖师、航空人员、母婴保健、核安全设备无损检验、核设施操纵、委托公证人、税务师、资产评估师、审计、房地产经纪、证券期货基金、银行、环评、卫生、通信、翻译、统计、出版、工程咨询、矿业权评估、不动产登记代理、水利质量检测、公路水运试验检测、设备监理、认证人员、精算师、机动车检测维修、文物保护、养老服务师，以及技能人员 13 项）。

### 2027-01-01 · 全部考试上线（第三、四批 #21~#73）
- 需求：「继续做完全部考试」——把《国家职业资格目录》剩余 52 项（专业技术人员 39 项 + 技能人员 13 项，热度 #21~#73）全部上线，`CatalogExamSeeder::FILES` 覆盖 72 项（含技能人员 13 项，唯一例外 tech:36 软考中级由 `DemoExamSeeder` 创建），目录 73 项全部为可学习考试。
- 数据文件（`apps/api/database/seeders/data/exams/`）：
  - 修复 `49_editor.php`（第 30 题知识点改为第 6 章 `期刊编辑出版规范`）与 `51_mining_rights_appraiser.php`（第 5 题改挂 `矿产资源规划与储量管理`，补第 1 章单选 1、第 2 章单选 1 + 多选 1）。
  - 新增 `52_real_estate_registrar.php` ~ `73_livestock_breeder.php` 共 22 份（不动产登记代理、水利质量检测、公路水运试验检测、设备监理、认证人员、精算师、机动车检测维修、文物保护工程、养老服务师、消防设施操作员、特种作业、安全保护服务、特种设备作业、建筑施工特种作业、健身娱乐服务、消防救援、航空运输服务、道路运输从业、危货运输从业、轨道交通服务、焊工、家畜繁殖员），每场 6 章 / 18 知识点 / ≥36 题带解析 + 2 张展示卷。
  - 为 #21~#73 全部 52 份文件补齐多选与判断题，统一达到 **≥22 单选 / ≥4 多选 / ≥4 判断**（满足 `PaperService::defaultCounts('standard')` = 22 单 / 4 多 / 4 判的展示卷抽题约束）。
- `CatalogExamSeeder::FILES` 追加第三批（#21~#51，跳过 #38 软考）与第四批（#52~#73），共 72 项，顺序严格对应 `DirectorySeeder::POPULARITY` 除 tech:36 外的顺序；72 份文件均通过离线校验（`/tmp/check_exam.php`：6 章、每章每知识点有题、题型/选项/答案/解析合法、展示卷标题与 25/45 分钟）。
- 修复 `HomeController::show()` 首页热门卷查询：原先对展示卷 `limit(120)` + `orderByDesc('id')`，展示卷增至 149 张后会把最早创建（最热门考试）的展示卷截掉，导致首页热门卷落在 15~20 号考试；现改为 `whereIn('kind', ['mock','standard','diagnostic'])` + `whereRaw("(meta->>'showcase')::boolean IS TRUE")` 且不再 limit，按 exam 分组取最新一张后按考试热度取 6 → 教资 / 法考 / CPA / 建造师 / 护士 / 执业医师。
- 数据规模（`migrate:fresh --seed` 后）：73 场考试 / 455 章 / 1408 知识点 / 2896 题 / 149 张试卷（diagnostic 73 + standard 73 + mock 1 + targeted 2）；目录 73 项 `online=73`；72 场目录考试合计 432 章 / 1334 知识点 / 2825 题（加软考中级 23 章 / 74 知识点 / 71 题）。
- 测试：`php artisan test` → **24 passed（43770 assertions）**；`npx tsc --noEmit` exit 0。
- 端到端（无头 Chromium + CDP，1440 与 390px）：首页 73 张考试卡按热度排序（首位教师资格考试、末位家畜繁殖员）；目录已上线 73 项、热门徽章 10 个；切「热门程度」前 10 为热门项，其后 监理工程师 → 造价工程师 → 注册安全工程师 → 注册消防工程师 → 注册建筑师 → 房地产估价师 → 注册城乡规划师；首页热门卷 6 张依次为 教资 / 法考 / CPA / 建造师 / 护士 / 执业医师 的标准模拟卷；点「消防设施操作员」写入 `zk-exam-id=61` 进入 `/center`，模拟考试页显示 2 张官方展示卷（标准模拟卷 30 题 60 分 45 分钟 / 摸底诊断卷 20 题 40 分 25 分钟，带「官方」徽章无删除按钮）；家畜繁殖员（id 73）同样 2 张官方展示卷；390px 首页、模拟页 `scrollWidth=390` 无横向溢出。截图：`final-home-top/bottom.png`、`final-directory-panel.png`、`final-mock-fire-operator.png`、`final-mobile-home2.png`、`final-mobile-directory.png`、`final-mobile-mock.png`（`.workbuddy/shots/`）。
- 文档同步：`README.md`（全部 73 项目录项上线、73 场考试 / 1408 知识点 / 2896 题、seed 注释 72 场目录考试）、`AGENTS.md`（seeder 覆盖 72 项、演示数据规模、测试断言 72 场）。

### 2027-01-01 · 会计等级细分（初/中/高/CPA）与年份版本（默认最新年份，往年搜索查看）
- 需求：「针对会计，还需要区分初级，中级，高级，注册会计师等，然后还要按照年份来区分」；补充要求「大纲，教材，试卷，习题等默认推荐的是最新年份的，往年的用户可以自己搜索，查看」。
- 等级细分：
  - `05_accounting.php` 考试名正名为「初级会计专业技术资格」（`short_name` 初级会计），目录仍挂 `tech:38`；新建 `74_accounting_intermediate.php`（中级会计专业技术资格 / 中级会计）与 `75_accounting_senior.php`（高级会计专业技术资格 / 高级会计），均 `directory => ['tech', 38]`、6 章 18 知识点、63 道带解析题（46 单 / 9 多 / 8 判）。
  - 注册会计师（`03_cpa.php`，tech:4）保持独立目录项。`CatalogExamSeeder` 新增 `EXTRA_FILES`（放中级/高级，导入在 `FILES` 之后，`FILES` 72 项仍保持目录唯一与热度严格递增契约）；`seedQuestions` 支持每题第 9 个元素 `year`；`hot_papers` 支持 `year`（传给 `pickFromBank` 并写入 `papers.year` 与 `meta.year`）；`Exam::create` 写入 `syllabus_editions`。
- 年份区分（默认最新年份 `date('Y')` = 2027，往年 2026/2025 可切换或搜索）：
  - 迁移：`2027_01_01_120000_add_year_to_questions_and_papers.php`（`questions.year` / `papers.year` smallint nullable + `(exam_id, year)` 索引）、`2027_01_01_120100_add_syllabus_editions_to_exams_table.php`（`exams.syllabus_editions` JSON）。模型 casts 同步加 `year` / `syllabus_editions`。
  - 大纲与教材：`Presenter::examDetail(Exam $exam, ?int $year)` 默认选 `syllabus_years` 最大值（最新版），按 `edition.kp_notes` 覆盖讲义 `summary`、附加章节 `year_note`，返回 `syllabus_years / default_year / selected_year / syllabus_edition`；`ExamController@show` 支持 `?year=`。章节/知识点 ID 跨年份共享，掌握度不丢。四场会计考试各配 3 个年份版本说明、变化要点、章节重点与核心知识点年度讲义（初/中/高/CPA 分别撰写）。
  - 抽题与试卷：`PaperService::pickFromBank` 支持 `opts['year']`（同年 +10 优先、不足跨年份补足）；新增 `defaultQuestionYear(Exam)`（题库 `max(year)`）；`createPaper` 写入 `year` 列且默认标题带年份；`Presenter::paperSummary` 返回 `year`；`PaperController` `rules()` 支持 `year`、`any_year`，`index` 支持 `?year=`，`createPaper` 未传 `year` 且非 `any_year` 时默认最新年份（mistake/review 除外）。实测：4 场会计考试选 2027 标准卷 30/30 全为 2027 题；选 2026 标准卷 19/19（全部 2026 池）入选 + 11 补足。
  - 题库年度分布：初级/中级/高级/CPA 四场均为 63 题（2027 池 22 单/4 多/4 判 = 30 题，2026 池 14 单/3 多/2 判 = 19 题，2025 池 10 单/2 多/2 判 = 14 题），各 6 张官方展示卷（每年 1 diagnostic + 1 standard）。后台 Filament 题目表单可编辑年份、试卷表与题目表显示年份列。
- 前端（`types.ts`、`hooks.ts`、`Study.tsx`、`Mock.tsx`、`Landing.tsx`、`globals.css`）：
  - `useExamDetail(id, year)` 支持年份查询。
  - 学习教材页顶部新增「考试大纲与教材版本」卡片（年份 tabs：2027 标「最新」/ 2026 / 2025，默认最新年份；版本标题、说明、变化要点列表、跨年份进度共享提示）；章节下显示 `year_note`，知识点显示 `{year} 版教材` 徽章；搜索框 placeholder 带当前年份；「练这一章 / 练这个知识点」携带当前 `year`。
  - 模拟考试页顶部新增「年份选择」卡（默认选中最新年份 2027，显示各年份卷数，另有「全部年份」），说明当前年份下筛卷与优先抽题规则；试卷记录默认只显示最新年份试卷（作答中的卷跨年份保留可见），头部新增试卷标题/年份搜索框；每张试卷显示 `{year} 年` 徽章；快速开考传 `year`（全部年份时传 `any_year: true`）。
  - 首页目录：会计专业技术资格卡片显示 `is-multi` 与初级/中级/高级 chips，点击打开选择弹窗而非直接进入初级；目录搜索也匹配已上线考试名称/简称（可搜「中级会计」「CPA」）。`DirectoryDetailModal` 重写支持多考试方向列表（名称、章节/知识点/题数、掌握度环、开始学习按钮）+ 财会相关证书区块（会计、CPA、税务师三个目录项 `tech:38 / tech:4 / tech:50` 互通），这三个目录卡点击都打开弹窗。弹窗带年份默认推荐说明。顺带修复原 `onlineExam={exams[0]}` 误传第一场考试的旧问题。
  - `globals.css` 新增年份 tabs、教材版本卡、模拟页年份卡与多等级弹窗样式（使用主题变量，兼容浅/深色，720px 移动端适配）。
- 测试与验证：
  - 新增 `tests/Feature/AccountingLevelsYearsTest.php`（5 tests，pgsql `DatabaseTransactions`）；全量 `php artisan test` → **29 passed（44,474 assertions）**；`npx tsc --noEmit` 通过。修复过程中修正了 `createPaper` 里 `$opts['year']` 误插在 `pickFromBank` 之后的顺序问题。
  - `migrate:fresh --seed --force` 后规模：**75 场考试 / 467 章 / 1444 知识点 / 3066 题 / 169 张试卷**（diagnostic 83 + standard 83 + mock 1 + targeted 2；其中 24 张带年份展示卷、252 道带年份题目）；目录 `online = 73`；`tech:38` 下 `exams` 按 id 为 初级(9) → 中级(74) → 高级(75)，首页考试卡三者按热度 #8 连续相邻。
  - CDP（无头 Chromium，1440 桌面 + 390px 移动）验证：会计弹窗 3 方向 + CPA/税务师互链、中级会计（id 74）进入 `/center`、教材页默认 2027 版讲义切 2026 后显示 2026 版讲义、初级模拟页默认仅显示 2027 两张官方卷切 2025 切全部年份与搜索「摸底」、CPA 弹窗反向列出初级/中级/高级/税务师、390px 弹窗与模拟页 `scrollWidth=390` 无横向溢出；浅/深/移动端截图复查通过（`.workbuddy/shots/acc-*.png`）。
  - 文档同步：`README.md`、`AGENTS.md`。

## 2027-01-01 · 中级 / 高级 / CPA 依据最新大纲更新教材、试卷与题库

- 背景：初级会计已按财政部 2026-12-28 发布的 2027 正式大纲完成升级；中级、高级、CPA 此前仅有概括性 2027 版本与各 63 题（2027 池 30 题、2026 池 19 题、2025 池 14 题），往年展示卷需跨年补题，且高级会计缺成本管理、行政事业单位财务、会计财务相关问题等内容。
- 官方大纲依据：
  - **高级会计**：财政部 2026-12-28 发布的《2027 年度高级会计专业技术资格考试大纲》——第五部分企业成本管理「（二）战略成本管理」新增「成本管理概念的转变」「战略成本管理的产生」；第十一部分会计财务相关问题将原「财务共享服务」并入「业财融合」，新增「数智化转型」「可持续信息披露」；财会〔2026〕11 号新列报准则 2027 年暂不引入；2027 年考试 5 月 15 日，开卷案例分析。
  - **中级会计**：截至 2027-01-01，2027 年度大纲尚未发布（预计 2027 年 4 月上旬），按最新 2026 年度大纲（2026-04-07 发布）与现行法规口径更新：财管新增预算体系、筹资实务创新、双重股权结构、私募股权投资基金、期权投资、流动负债管理策略；经济法新增国家出资公司组织机构特别规定、政府采购程序与监督检查拆分；实务总论纳入可持续信息披露。
  - **CPA**：截至 2027-01-01，2027 年大纲尚未发布（预计 2027 年 3 月前后），按最新 2026 年度专业阶段大纲（2026-03-04 发布）与现行法规口径更新：会计新增可持续信息披露、AI 在会计审计领域的应用、无形资产出租与减值，非货币性资产交换/租赁/债务重组单列成章；审计新增企业可持续信息鉴证；税法按 2026-01-01 施行的《增值税法》口径并强化车辆购置税/车船税/印花税；战略新增市场环境分析、平台型组织结构，数字化技术调整为「公司战略与数智化转型」，新增公司战略与可持续发展管理与 ESG 绩效衡量。
- 实现（沿用初级 2027 升级模式，幂等非破坏）：
  - 新增通用 `Database\Seeders\Accounting2027UpgradeSeeder`：支持章节重命名（并同步所有年份 `chapter_notes` 键）、更新章节说明、新增/更新知识点、重建 2027 版本（全量 KP 讲义 + 回退）、为 2026/2025 合并新增 KP 的往年对照说明、按题干去重导入带年份题目、原位更新 6 张展示卷（清理无作答的旧展示卷）。
  - 数据文件：`database/seeders/data/accounting_intermediate_2027.php`、`accounting_senior_2027.php`、`cpa_2027.php`；注册在 `DatabaseSeeder` 的 `JuniorAccounting2027Seeder` 之后。
  - 高级会计 6 章重命名：第 2 章「全面预算、成本管理与绩效评价」、第 3 章「企业投资融资、集团资金管理与并购重组」、第 6 章「金融工具、行政事业单位财务与会计财务相关问题」（仍保持 6 章，覆盖官方 11 个部分）。
  - 知识点与题量：中级 28 KP / 108 题（新增 10 KP），高级 31 KP / 108 题（新增 13 KP），CPA 32 KP / 108 题（新增 11 KP）；三场考试均为 2027 池 48 题（34 单/7 多/7 判）、2026 池 30 题（22/4/4）、2025 池 30 题（22/4/4），每个 KP 均有配套题目。
  - 展示卷与动态组卷：三场考试 6 张官方展示卷（3 年 × 诊断+标准）全部 100% 取自当年题库；`?year=2026` 动态组卷也 100% 当年题。
- 验证：
  - 执行 `php artisan db:seed --class=Accounting2027UpgradeSeeder --force` 成功（中级 108 题、高级 108 题、CPA 108 题）。
  - 新增 `tests/Feature/Accounting2027UpgradeTest.php`（4 tests）；全量 `php artisan test` → **37 passed（46,521 assertions）**。
  - 全库规模：**75 场考试 / 467 章 / 1493 知识点 / 3295 题 / 169 张试卷**（带年份题目 481 道）。
- 后续：官方发布 2027 年度中级会计（预计 2027-04 上旬）与 CPA（预计 2027-03 前后）大纲后，对照新大纲校准两场考试的 `changes / chapter_notes / kp_notes` 并补充新增考点题目。

## 2027-01-01 · 考试分类介绍、最近一场考试信息与邮箱订阅

- 需求：每个考试分类新增介绍模块（让考生了解考试），展示当前最近一场考试信息，并引导用户留下邮箱订阅报名提醒与对应考试的最新信息。
- 后端：
  - 迁移 `2027_01_01_130000_add_intro_and_schedule_to_directory_items_table.php`：`directory_items` 新增 `intro` JSON（`tagline / summary / facts / tips`）与 `schedule` JSON（`year / title / registration / exam_date / exam_start / note / source / updated_at`），`DirectoryItem` 模型增加 array cast，`Directory::payload()` 每项输出 `intro` / `schedule`。
  - 迁移 `2027_01_01_130100_create_exam_subscriptions_table.php`：`exam_subscriptions`（`directory_item_id`、`exam_id` 可空、`email`、`status`、`source`、时间戳与索引）；模型 `ExamSubscription`。
  - `POST /api/subscriptions`（`SubscriptionController`，`throttle:10,1`）：校验邮箱与分类存在、`exam_id` 必须属于该分类；邮箱小写去空格；同分类+方向+邮箱幂等（首次 201 `already:false`，重复 200 `already:true`）。
  - `DirectoryIntroSeeder` + `database/seeders/data/directory_intros.php`：为全部 73 项写入介绍与 2027 年最近一场考试信息；人工整理 29 个重点分类（会计初/中/高、CPA、税务师、教资、法考、建造师、护士、卫生资格、经济师、软考、执业药师、社工、消防等，含 2027 已公布的报名/考试时间与官方来源），其余条目按目录字段生成通用介绍与「待官方公布」安排；信息截至 2027-01-01。
  - 管理后台：新增 `Subscriptions` 资源（「系统」分组，列表/筛选/搜索/删除，侧栏角标显示订阅中数量）；`DirectoryItemForm` 新增「考试介绍与最近一场考试」区块可在线维护。
- 前端：
  - `types.ts` 新增 `DirectoryIntro` / `DirectorySchedule`，`DirectoryItem` 增加 `intro` / `schedule`。
  - `Landing.tsx` 的 `DirectoryDetailModal` 依次展示：考试介绍（定位 + 介绍 + 要点两列 + 提示）→ 最近一场考试（报名时间、考试时间、倒计时 chip、备注、来源/更新时间）→ 邮箱订阅表单（分类下有多个考试时可选择订阅方向；成功显示已订阅态与「更换邮箱」；状态记 localStorage `zk-exam-subs`）；`Icon.tsx` 新增 `mail` / `bell`。
  - `globals.css` 末尾新增 `.dir-intro* / .dir-exam-next* / .dir-sub-*` 样式（全部用主题变量，≤720px 单列）。
- 验证：新增 `tests/Feature/SubscriptionApiTest.php`（5 tests）；全量 `php artisan test` → **42 passed（47,076 assertions）**；`npm run typecheck:web` 与 `npm run build:web` 通过。
- 说明：当前订阅仅落库并在后台可查看，尚未接入实际邮件发送（后续可加队列任务按 `schedule.registration` 时间发送报名提醒）。

## 2027-01-01 · 初级会计按 2027 官方大纲与教材实际章节重写为 19 章

- 背景：初级会计原为 6 章整合结构（会计概述与会计基础 / 资产 / 负债与所有者权益 / 收入费用利润 / 财务报表与成本核算 / 经济法基础），与财政部 2027 年官方大纲及《初级会计实务》《经济法基础》教材实际章节（11 章 + 8 章 = 19 章）不一致。
- 实现（`JuniorAccounting2027Seeder` 重写，幂等非破坏）：
  - 新章节结构（19 章）：《初级会计实务》第 1～11 章（总论、会计基础、资产、负债、所有者权益、收入、费用、利润、财务报告、产品成本核算、政府会计基础）；《经济法基础》第 1～8 章（总论、会计法律制度、支付结算法律制度、税法概述及货物和劳务税法律制度、所得税法律制度、财产和行为税法律制度、税收征管法律制度、劳动合同与社会保险法律制度），章节名以「初级会计实务 · 第X章 …」「经济法基础 · 第X章 …」区分科目。
  - 知识点重构为 61 个（实务 42 + 经济法 19），每个知识点均有配套题目；原 36 个知识点与 157 道题通过「旧知识点 + 题干关键词」规则迁移（保留原题、年份与作答记录，跨节题目可关联多个新知识点），并新增 4 道 2027 新题（会计职业道德、政府会计准则体系、营业成本、税金及附加），题库共 161 题。
  - 三个年份版本（2027/2026/2025）的 `chapter_notes`（19 章）与 `kp_notes`（61 个知识点）统一按新结构重写；`exam.description` 更新为 19 章说明；6 张官方展示卷原位重抽（标题不变）。
  - 保留旧 6 章结构识别逻辑：首次在旧库 / 新库执行时先补齐历史 2027 数据再迁移；重复执行不会重复建章或重复加题。
- 验证：`php artisan migrate:fresh --seed` 成功；`php artisan db:seed --class=JuniorAccounting2027Seeder --force` 重复执行幂等（第二次新增 0 题）；新增 `AccountingLevelsYearsTest::test_junior_accounting_uses_actual_nineteen_chapters_from_official_syllabus`，`CatalogExamProfilesTest` 对初级按 19 章校验；全量 `php artisan test` → **43 passed（47,550 assertions）**。
- 全库规模：**75 场考试 / 480 章 / 1518 知识点 / 3299 题 / 169 张试卷**（初级会计 19 章 / 61 KP / 161 题）。

## 2027-01-01 · 全部考试统一 2027/2026 双年份版本 + 第一批实际大纲章节重写

- 需求确认：全部 73 个分类（75 场考试）按实际年份与大纲重写，分批推进；所有分类只保留 2027 与 2026 两个年份版本（不再写 2025 历史）；2027 官方大纲尚未发布的考试按 2026 最新大纲口径编写并在版本说明中标注。
- 新增 `CatalogSyllabusYearsSeeder`（注册在 `DatabaseSeeder` 中 `Accounting2027UpgradeSeeder` 之后，幂等）：
  - **年份统一**：全部 75 场考试写入 2027 / 2026 两个 `syllabus_editions`（含 `chapter_notes` 与全部 KP 的 `kp_notes`）；会计四场删除 2025 版本与 2025 展示卷，2025 题目并入 2026 题池；初级 2026 题池由 19 题补足到 33 题（22 单/5 多/4 判以上，满足标准卷）。
  - **题目双年份**：非会计考试现有题库标为 2027 并克隆生成 2026 对照题库（同题干同知识点），全部考试 2027/2026 题池均满足标准卷题型下限（22 单选 / 4 多选 / 4 判断），无未标年份题目。
  - **展示卷**：全部 75 场考试统一 4 张公开年份展示卷（2027/2026 × 摸底诊断/标准模拟，标题 `{short_name} · {年份} 摸底诊断卷/标准模拟卷`），100% 取自当年题库；旧展示卷无作答删除、有作答降级保留。公开 showcase 共 300 张。
  - **第一批实际章节重写**（数据 `database/seeders/data/catalog_syllabus_batch1.php`）：教师资格 11 章、法律职业资格 8 章、建造师 12 章、护士执业资格 9 章、执业医师 10 章、执业药师 8 章、经济专业技术资格 10 章、社会工作者职业资格 10 章；按 `kp_map` 迁移全部知识点与题目，章节均有知识点与题目。
- 测试更新：`CatalogExamProfilesTest` 按各考试实际章节数校验并校验 4 张纯年份展示卷；`AccountingLevelsYearsTest` / `Accounting2027UpgradeTest` 改为 2027/2026 双年份与 4 张展示卷；新增 `CatalogSyllabusYearsTest`（2 tests：全部考试双年份与题池/展示卷、第一批章节结构）。全量 `php artisan test` → **45 passed（83,589 assertions）**。
- 全库规模：**75 场考试 / 510 章 / 1518 知识点 / 6113 题（2027 池 3086 / 2026 池 3027）/ 305 张试卷（公开 showcase 300 张）**。
- 后续：按报考热度分批重写其余 63 个分类的章节结构（下一批 #11 起：监理、造价、安全、消防、建筑师、评估师、规划师、专利代理师、导游、演出经纪等），在 `catalog_syllabus_batch1.php` 基础上按批次追加。

## 2027-01-01 · 第二批分类实际大纲章节重写（热度 #11 ~ #20）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch2.php`，`CatalogSyllabusYearsSeeder` 改为 `glob('catalog_syllabus_batch*.php')` 自动合并全部批次（幂等）。
- 第二批 10 场考试按 2026 最新大纲 / 教材章节重写（2027 大纲未发布者在版本说明标注按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 监理工程师 9 章（概述与执业 / 项目监理机构 / 监理法规 / 合同订立履行 / 索赔变更 / 质量控制 / 投资控制 / 进度控制 / 监理资料与风险管理）
  - 造价工程师 8 章（概述 / 全过程管理 / 造价构成 / 清单编制计价 / 设计阶段 / 施工阶段 / 资金时间价值与方案评价 / 设备更新）
  - 注册安全工程师 10 章（法律体系 / 责任制与规章 / 风险管控与隐患 / 应急与事故调查 / 机械电气 / 防火防爆 / 特种设备危化品 / 职业病与健康监护 / 安全评价 / 安全文化标准化）
  - 注册消防工程师 10 章（燃烧基础 / 建筑分类耐火 / 总平面防火分隔 / 安全疏散 / 消防给水 / 自动喷水 / 火灾报警 / 其他消防设施 / 消防安全管理 / 法规与案例）
  - 注册建筑师 8 章（设计程序与场地 / 民用建筑规定 / 建筑构造 / 结构与荷载 / 建筑设备 / 建筑物理 / 建筑历史 / 执业与业务管理）
  - 房地产估价师 8 章（概述执业 / 制度政策 / 原则方法 / 价格因素 / 估价实务 / 土地估价 / 房地产税收 / 不动产登记）
  - 注册城乡规划师 8 章（概述体系 / 国土空间规划 / 总规与详规 / 交通市政 / 管理与法规 / 相关知识 / 实施批后 / 村庄规划）
  - 专利代理师 8 章（制度与代理 / 保护客体与授权 / 申请与审查 / 期限与实施 / 保护与侵权 / 商标法 / 著作权法 / 反不正当竞争与技术合同）
  - 导游资格 8 章（职业规范 / 业务流程 / 语言讲解 / 政策法规 / 历史文化建筑 / 民族宗教风物 / 安全应急 / 文明旅游礼仪）
  - 演出经纪人员资格 8 章（概述职业道德 / 许可与内容规范 / 项目策划运营 / 经纪合同艺人 / 法律基础 / 场所舞台安全 / 思想政治文艺方针 / 行风建设）
- 测试：`CatalogExamProfilesTest` 与 `CatalogSyllabusYearsTest` 合并全部批次数据校验 18 场重写考试章节；全量 `php artisan test` → **45 passed（83,879 assertions）**。
- 全库规模：**75 场考试 / 535 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 下一批：#21 起（医师/药师之后的卫生资格、审计、税务师、统计、出版、银行、证券期货基金、翻译、养老服务师、消防设施操作员、特种作业等）。

## 2027-01-01 · 第三批分类实际大纲章节重写（热度 #21 ~ #30）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch3.php`，Seeder 自动合并全部批次（幂等）。
- 第三批 10 场考试按 2026 最新大纲 / 教材章节重写（2027 大纲未发布者标注暂按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 船员资格 7 章（适任与值班 / 避碰总则号灯号型 / 互见与能见度不良避让 / 航海学基础 / 船舶结构与设备 / 海上救生消防 / 船员权益与疲劳管理）
  - 执业兽医资格考试 9 章（解剖组织 / 生理 / 生化 / 药理 / 微生物免疫 / 临床诊断 / 病理 / 动物防疫检疫法规 / 兽医执业与处方药）
  - 注册验船师 7 章（检验制度与机构 / 结构与强度 / 稳性与载重线 / 安全设备 / 防污染 / 检验实务 / 安全管理体系与审核）
  - 新闻记者职业资格 9 章（新闻理论与价值 / 采访 / 写作 / 编辑 / 评论 / 融媒体与数据新闻 / 传播法规 / 著作权与隐私 / 职业道德）
  - 广播电视播音员主持人资格 8 章（概述素养 / 普通话语音 / 播音创作基础 / 新闻评论播音 / 节目主持实务 / 广电管理制度 / 播出规范 / 职业道德与资格管理）
  - 注册测绘师 8 章（管理与法规 / 大地与控制测量 / 工程测量与变形监测 / 摄影测量遥感 / 地图制图 / 地理信息工程 / 海洋测绘 / 地籍不动产测绘）
  - 注册核安全工程师 9 章（法规与监管 / 辐射防护与废物 / 反应堆物理热工 / 核电厂系统 / 安全分析与严重事故 / 运行与应急 / 辐射监测与人员防护 / 质保与安全文化 / 人因与事件报告）
  - 注册计量师 8 章（法规与监管 / 测量数据处理 / 基准与标准 / 检定校准实务 / 专业计量技术 / 计量管理体系 / 实验室认可与资质认定 / 内审与管理评审）
  - 特种设备检验检测人员资格 9 章（安全法律制度 / 锅炉检验 / 压力容器与管道 / 电梯检验 / 起重机械与厂内车辆 / 索道与游乐设施 / 无损检测 / 安全附件与试验 / 事故调查处理）
  - 勘察设计注册工程师 8 章（法规与执业 / 工程力学与结构 / 混凝土与钢结构 / 岩土与地基基础 / 建筑与设备设计 / 道路桥梁设计 / 施工图审查与质量控制 / 建筑节能与绿色建筑）
- 测试：`CatalogSyllabusYearsTest` 覆盖批次扩至 28 场重写考试；全量 `php artisan test` → **45 passed（84,151 assertions）**。
- 全库规模：**75 场考试 / 557 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 下一批：#31 起（注册环保工程师、注册化工工程师、注册公用设备工程师、注册电气工程师、注册土木工程师、卫生资格、审计、税务师、统计、出版、银行、证券期货基金、翻译、养老服务师、消防设施操作员、特种作业等）。

## 2027-01-01 · 第四批分类实际大纲章节重写（热度 #31 ~ #40）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch4.php`，Seeder 自动合并全部批次（幂等）；#38 计算机技术与软件（软考中级）原已为 23 章，本批不重复重写。
- 第四批 9 场考试按 2026 最新大纲 / 教材章节重写（2027 大纲未发布者标注暂按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 拍卖师 8 章（概述与原则 / 标的审核鉴定 / 委托公告展示 / 拍卖会与竞价主持 / 佣金税费结算交付 / 资格与执业 / 法律责任与强制拍卖 / 房地产与无形资产拍卖）
  - 航空人员资格 9 章（法规与执照 / 飞行原理与结构 / 航空气象 / 空域与飞行规则 / 管制与无线电通信 / 人为因素与 CRM / 安全与事故预防 / 航空生理与客舱安全 / 应急医疗处置）
  - 母婴保健技术服务人员资格 9 章（法律制度与监管 / 生殖解剖生理 / 婚前检查与婚育指导 / 孕期保健与产检 / 分娩机制与接产 / 新生儿窒息复苏 / 妊娠合并症并发症 / 儿童生长发育与计划免疫 / 计划生育技术服务）
  - 核安全设备无损检验人员资格 9 章（法规与分级 / 无损检测基础 / 射线 / 超声 / 磁粉 / 渗透 / 涡流 / 工艺与质量控制 / 缺陷验收与报告）
  - 核设施操纵人员资格 8 章（执照与值班 / 反应堆物理热工 / 核电厂系统 / 正常运行操作监视 / 事故处理与应急 / 辐射防护 / 安全文化与防人因 / 经验反馈）
  - 中国委托公证人资格（香港、澳门）7 章（制度与资格 / 证明事项范围 / 受理审查查证 / 证明文书格式 / 相关法律实务 / 违规责任与转递 / 监督管理考核）
  - 税务师 7 章（税法基础与增值税 / 消费税与财产行为税 / 企业所得税 / 个人所得税 / 税务管理与涉税服务 / 征管法与行政复议 / 财务与会计）
  - 资产评估师 8 章（基础与执业 / 基本方法 / 机器设备与流动资产 / 房地产 / 无形资产与企业价值 / 相关法律 / 财务会计报表 / 财务管理与资金时间价值）
  - 审计专业技术资格 8 章（概述与体系 / 程序与方法 / 财政财务收支审计 / 绩效审计 / 经济责任与专项审计调查 / 内控与风险评估 / 审计法律法规 / 案例分析）
- 测试：`CatalogSyllabusYearsTest` 覆盖批次扩至 37 场重写考试；全量 `php artisan test` → **45 passed（84,391 assertions）**。
- 全库规模：**75 场考试 / 576 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 下一批：#41 起（卫生资格、出版、翻译、银行、证券期货基金、统计、消防设施操作员、特种作业、养老服务师等剩余分类）。

## 2027-01-01 · 第五批分类实际大纲章节重写（热度 #41 ~ #50）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch5.php`，Seeder 自动合并全部批次（幂等）。
- 第五批 10 场考试按 2026 最新大纲 / 教材章节重写（2027 大纲未发布者标注暂按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 房地产经纪专业人员职业资格 8 章（行业与执业 / 交易制度 / 商品房销售 / 存量房流程 / 代理居间 / 交易税费 / 纠纷投诉 / 风险与法律责任）
  - 证券期货基金业从业人员资格 9 章（金融市场与证券基础 / 证券法规监管 / 证券业务与执业 / 基金募集运作与信披 / 期货基础与制度 / 期货从业风控 / 职业道德诚信 / 适当性与反洗钱 / 违法违规责任）
  - 银行业专业人员职业资格 8 章（银行体系与经营原则 / 商业银行业务 / 个人理财 / 风险管理 / 资产负债与流动性 / 内控合规 / 反洗钱与消保 / 法规与职业操守）
  - 环境影响评价工程师 9 章（环保法规制度 / 标准与导则 / 工程分析与源强 / 大气与水 / 地下水土壤与声 / 生态固废与风险 / 污染防治 / 竣工验收 / 公众参与信息公开）
  - 卫生专业技术资格 9 章（医学基础 / 医疗伦理沟通 / 基础护理 / 内科护理 / 外科急救 / 重症与心肺复苏 / 妇产科 / 儿科 / 院感与卫生法规）
  - 通信专业技术人员职业资格 9 章（系统与信号传输 / 无线与移动 / 计算机网络与 IP / 电信网与光传送 / 勘察设计 / 施工监理 / 概预算招投标 / 法规 / 安全生产与职业道德）
  - 翻译专业资格 8 章（概述与素养 / 英汉对比 / 翻译技巧 / 文体翻译 / 口译基础技巧 / 质量控制 / 伦理保密 / 术语规范）
  - 统计专业技术资格 9 章（基础与调查 / 整理分布 / 集中离散 / 时间序列与指数 / 概率抽样推断 / 相关回归 / 统计法 / 资料管理公布 / 职业道德责任）
  - 出版专业技术人员职业资格 8 章（概述管理 / 选题组稿审稿 / 校对设计 / 印刷成本定价 / 发行营销 / 著作权合同 / 质量管理 / 数字与期刊出版）
  - 工程咨询（投资）专业技术人员职业资格 9 章（概述执业 / 规划咨询与投资决策 / 可行性研究 / 投资估算财务评价 / 项目管理 / 后评价 / 法规 / 招投标合同 / 风险保险）
- 测试：`CatalogSyllabusYearsTest` 覆盖批次扩至 47 场重写考试；全量 `php artisan test` → **45 passed（84,687 assertions）**。
- 全库规模：**75 场考试 / 602 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 下一批：#51 起（出版之后的剩余分类：银行/证券已完、统计已完，剩余主要为消防设施操作员、特种作业、养老服务师、专利/翻译等长尾技能类与其余目录项）。

## 2027-01-01 · 第六批分类实际大纲章节重写（热度 #51 ~ #60）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch6.php`，Seeder 自动合并全部批次（幂等）。
- 第六批 10 场考试按 2026 最新大纲 / 教材章节重写（2027 大纲未发布者标注暂按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 矿业权评估师 9 章（资源与矿业权制度 / 法规 / 基本方法 / 勘查储量 / 参数与探矿权 / 采矿权 / 税费 / 折现率风险 / 报告责任）
  - 不动产登记代理专业人员 8 章（概述机构 / 程序查询 / 权利登记 / 登记类型 / 代理执业 / 错误赔偿 / 争议处理 / 信息化）
  - 水利工程质量检测员 8 章（概述管理 / 原材料 / 混凝土土工 / 金属结构机电 / 抽样数据 / 质量体系 / 监督验收 / 法规职业道德）
  - 公路水运工程试验检测人员 9 章（管理与数据 / 公路材料 / 路基路面 / 桥隧 / 水运 / 耐久性 / 抽样评定 / 资质信用 / 质量责任职业道德）
  - 设备监理师 8 章（概述执业 / 采购合同 / 设计监理 / 制造监理 / 安装调试 / 进度 / 投资 / 质量安全信息）
  - 认证人员 8 章（概述制度 / 管理体系 / 产品认证 / 服务人员认证 / 机构管理 / 审核实施 / 监管认可 / 行为规范责任）
  - 精算师 8 章（利息与生存模型 / 寿险 / 非寿险 / 投资与资产负债 / 模型数据 / 职业操守 / 偿付能力 / 报告披露）
  - 机动车检测维修人员 8 章（结构与管理 / 安全环保检测 / 发动机底盘 / 电气电控 / 故障诊断 / 新能源 / 维修质量 / 职业道德安全环保）
  - 文物保护工程从业资格 8 章（法规原则 / 勘察设计 / 传统建筑修缮 / 石质文物 / 施工监理 / 安全防护 / 从业规范 / 灾害应急）
  - 养老服务师 8 章（老龄化与体系 / 生理心理营养 / 日常生活照护 / 健康监测康复 / 失智照护 / 质量管理 / 安全防范 / 临终关怀团队）
- 测试：`CatalogSyllabusYearsTest` 覆盖批次扩至 57 场重写考试；全量 `php artisan test` → **45 passed（84,959 assertions）**。
- 全库规模：**75 场考试 / 624 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 下一批：#61 起（剩余 16 个长尾分类，主要为技能人员类与部分准入类：消防设施操作员、特种作业、烟花爆竹、建筑施工特种作业、道路运输从业、出租汽车驾驶员、机动车维修、保安员等）。

## 2027-01-01 · 第七批分类实际大纲章节重写（热度 #61 ~ #70，技能人员类）

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch7.php`，Seeder 自动合并全部批次（幂等）。
- 第七批 10 场技能人员类考试按 2026 最新国家职业技能标准 / 教材章节重写（2027 大纲未发布者标注暂按 2026 版备考），全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目：
  - 消防设施操作员 9 章（概述与法规 / 燃烧火灾基础 / 设施基础 / 火灾自动报警 / 自动灭火与防排烟 / 消防给水消火栓 / 消防控制室管理 / 防火巡查与初期处置 / 消防档案培训演练）
  - 特种作业人员 9 章（管理与责任 / 电工安全 / 电气防火防爆防雷 / 焊接热切割 / 高处作业 / 危化品与制冷 / 中毒窒息急救 / 危险源辨识防护 / 事故报告应急）
  - 安全保护服务人员 7 章（职责法规 / 门卫守护 / 巡逻检查 / 消防与突发处置 / 民航安检 / 勤务记录器械 / 沟通服务）
  - 特种设备安全管理和作业人员 9 章（法规与安全管理 / 锅炉 / 压力容器气瓶 / 电梯 / 起重机械 / 场车游乐设施索道 / 日常检查保养 / 定期检验 / 事故报告应急）
  - 建筑施工特种作业人员 8 章（概述法规 / 建筑电工 / 脚手架 / 起重机械与司索信号 / 高处作业吊篮 / 隐患排查 / 常见事故预防 / 应急救援急救）
  - 健身和娱乐场所服务人员 9 章（职业资格与场所规范 / 运动人体科学 / 救生观察入水 / 解脱拖带 / 溺水急救与心肺复苏 / 泳池水质安全管理 / 健身服务运动处方 / 滑雪潜水 / 攀岩保护）
  - 消防和应急救援人员 9 章（职责法规 / 燃烧与建筑火灾 / 灭火战术器材 / 消防装备 / 森林火灾扑救 / 自然灾害与事故救援 / 水域山地救援 / 现场急救自救互救 / 心理援助灾后处置）
  - 航空运输服务人员 9 章（运输系统法规 / 客舱服务 / 客舱安全应急 / 机场运行指挥保障 / 值机行李 / 候机登机服务 / 机场应急 / 航空安保 / 职业健康安全）
  - 道路运输从业人员 8 章（法规资格 / 车辆检查安全驾驶 / 旅客运输 / 货物运输组织 / 出租网约车 / 事故预防处置 / 节能维护 / 动态监控记录）
  - 危险货物、化学品运输从业人员 9 章（法规资格 / 分类包装 / 托运单证 / 装卸安全 / 车辆行车安全 / 水路运输 / 泄漏火灾处置 / 职业危害防护 / 应急预案污染处置）
- 测试：`CatalogSyllabusYearsTest` 覆盖批次扩至 67 场重写考试；全量 `php artisan test` → **45 passed（85,255 assertions）**。
- 全库规模：**75 场考试 / 650 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**。
- 剩余：#71 起 6 个分类（保健调理/康复理疗类、演出经纪已完、以及其他技能类与准入类长尾）。

## 2027-01-01 · 第八批（收尾）分类实际大纲章节重写

- 新增数据文件 `database/seeders/data/catalog_syllabus_batch8.php`；`CatalogSyllabusYearsSeeder` 抽出公共 `restructureChapters()`，会计三场（注册会计师 / 中级会计 / 高级会计）也按实际章节重写，并用 `refreshEditionNotes()` 刷新 2027/2026 版本的 `chapter_notes` 与 `kp_notes`（保留原版本标题、说明与变化要点）。
- 第八批 6 场考试按实际大纲 / 教材章节重写（全部知识点与题目按 `kp_map` 归位、每章均有知识点与题目）：
  - 轨道交通运输服务人员 12 章（系统与运营组织 / 安全法规 / 司机职责 / 线路站场 / 信号通信 / 列控 / 出乘整备 / 操纵制动 / 正常行车站停 / 故障与突发处置 / 行车组织安全控制 / 客运服务与车站设备）
  - 焊工 11 章（方法与分类 / 电弧冶金 / 焊接材料 / 焊条电弧焊 / 气体保护焊 / 气焊气割 / 焊缝缺陷与无损检测 / 焊接质量控制 / 焊接安全与职业防护 / 特殊焊接与焊工管理 / 职业道德与法律责任）
  - 家畜繁殖员 11 章（生殖器官生理 / 发情鉴定配种适期 / 采精精液处理 / 输精 / 同期发情胚胎移植 / 种公畜饲养 / 母畜妊娠围产 / 幼畜护理培育 / 繁殖记录指标 / 选种选配 / 动物防疫与站点管理）
  - 注册会计师 28 章（会计 6 章 + 审计 6 章 + 财务成本管理 4 章 + 税法 4 章 + 经济法 3 章 + 公司战略与风险管理 5 章）
  - 中级会计 19 章（中级会计实务 8 章 + 财务管理 6 章 + 经济法 5 章）
  - 高级会计 11 章（对应 2027 正式大纲 11 部分：战略与财务战略 / 全面预算管理 / 风险管理与内控 / 投资融资集团资金并购重组 / 成本管理 / 企业并购 / 绩效评价 / 财务共享与业财融合 / 金融工具 / 企业合并与合并报表 / 行政事业单位财务与会计财务相关问题）
- 测试：`CatalogSyllabusYearsTest` 覆盖全部 73 场重写考试；`Accounting2027UpgradeTest` 更新为中级 19 章 / 高级 11 章 / CPA 28 章并校验高级新章节名；全量 `php artisan test` → **45 passed（85,604 assertions）**。
- 全库规模：**75 场考试 / 706 章 / 1518 知识点 / 6113 题 / 305 张试卷（公开 showcase 300 张）**，全部考试均不再使用 6 章整合结构，章节重写全部收尾。

## 2027-01-01 · 法考章节与题库修复（去重 + 扩充知识点）

- 问题：法考仅 8 章 23 个知识点；题库 2026 题池由 2027 克隆而来，39 道题题干跨年份完全重复（每年仅 39 道原题）。
- 新增 `LegalExamUpgradeSeeder`（数据 `database/seeders/data/legal_exam_2027.php`，注册在 `Accounting2027UpgradeSeeder` 之后、`CatalogSyllabusYearsSeeder` 之前）：
  - 按法考客观题 15 个科目重写章节：习近平法治思想、法理学、宪法、中国法律史、刑法、民法、刑事诉讼法、民事诉讼法、行政法与行政诉讼法、商法、经济法、国际法、国际私法、国际经济法、司法制度和法律职业道德。
  - 知识点由 23 个扩充至 57 个（新增 34 个，全部有配套题目）；原 23 个知识点与题目按 `existing_kp_map` 归位。
  - 2027 题池 79 题（62 单选 / 10 多选 / 7 判断，保留原 39 题并新增 40 题）；2026 题池整体替换为 74 道全新题（57 单选 / 8 多选 / 9 判断），共 153 题且题干全库无重复；判断题统一为 A 正确 / B 错误格式。
  - `CatalogSyllabusYearsSeeder` 随后刷新法考 2027/2026 版本说明、教材讲义与 4 张纯年份展示卷（2027/2026 × 诊断 20 题 / 标准 30 题）。
- 测试：新增 `CatalogSyllabusYearsTest::test_legal_exam_has_no_duplicate_questions_and_complete_knowledge_points`；`CatalogExamProfilesTest` 与 `CatalogSyllabusYearsTest` 法考章节数改为 15；全量 `php artisan test` → **46 passed（86,740 assertions）**。
- 全库规模：**75 场考试 / 713 章 / 1552 知识点 / 6188 题 / 300 张公开年份展示卷**。

## 2027-01-01 · 项目体检与下一步路线图

- 新增 `.agent/roadmap.md`：盘点现状（75 场考试 / 713 章 / 1552 知识点 / 6188 题 / 300 张展示卷、CI 门禁与 ECS 自动部署），按风险列出 P0 安全问题（`/settings/ai` 写接口、`/ai/outline`、`/export` 无管理员鉴权；AI 消耗接口无限流）、P1 订阅只落库不发送、2026 题池克隆债务、运维缺少备份回滚与队列/定时任务、工程缺少前端 lint 与静态分析，并给出阶段 0~4 路线图、Top 5 立即执行项与三个月验收指标。
- `.agent/README.md` 增加 `roadmap.md` 索引。

## 2027-01-02 · 阶段 0 安全止血与工程基线 + 订阅邮件闭环

- **管理类 API 鉴权**：新增 `App\Http\Middleware\EnsureAdmin`（别名 `admin.api`），`PUT /api/settings/ai`、`POST /api/settings/ai/test`、`POST /api/ai/outline`、`GET /api/export` 改为仅管理员 Bearer Token 可访问（游客 401 / 普通用户 403）；`GET /api/export` 改为分块流式输出，修复整库导出内存溢出（128M 限制）。测试见 `AdminApiGuardTest`。
- **AI 限流与用量统计**：组卷 60/分、AI 组卷 30/分、AI 诊断与 AI 大纲 20/分；新增 `App\Support\AiUsage` 在 `AiClient::chat` 成功/失败时按天计数到 `settings.ai_usage`（保留 30 天），后台 AI 配置页显示今日与近 30 天统计。
- **反馈截图治理**：新增 `php artisan feedback:prune [--days=180]` 清理超期已处理反馈与孤儿截图，`routes/console.php` 注册每日 03:30 定时任务。
- **前端工程基线**：接入 ESLint（`eslint-config-next` 16，0 error / 25 warning）与 Prettier（忽略 `globals.css`），新增 `npm run lint:web` / `format:web` / `format:check:web`，CI 与 `release.mjs` 均已纳入；依赖审计以告警方式加入 CI，新增 `.github/dependabot.yml`。Larastan 因当前网络下载 phpstan 包过慢暂缓接入，保留在路线图阶段 0 待办。
- **订阅邮件闭环**：迁移 `2027_01_02_000000_add_notifications_to_exam_subscriptions_table.php` 增加 `unsubscribe_token` / `notified_events` / `last_notified_at`；新增 `ExamSubscriptionMail` 与邮件模板（确认邮件 + 临近考试提醒），订阅首次成功发确认邮件（重复提交不重发），新增 `GET/POST /api/subscriptions/unsubscribe` 与前台 `/unsubscribe` 退订页，新增 `php artisan subscriptions:notify [--days=14] [--dry-run]` 并注册每日 09:00 定时任务；本地 `.env` 已配置真实 163 SMTP 并实测发信成功（密钥只存本地 `.env`，未进仓库）。测试见 `SubscriptionMailTest`。

## 2027-01-02 · 阶段 1 账号闭环与反馈邮件回复

- **找回密码**：新增 `POST /api/auth/forgot-password`（防邮箱枚举，`Password::broker()->createToken` + `PasswordResetMail`，链接指向 `/reset-password?token=...&email=...`）与 `POST /api/auth/reset-password`（重置密码并清空旧 Sanctum 令牌）；前台新增 `/forgot-password`、`/reset-password` 页面，登录页密码栏增加「忘记密码？」入口。
- **账号注销**：新增 `DELETE /api/account`（需登录 + 校验当前密码，事务内删除个人学习数据、同邮箱订阅、登录令牌与账号）；新增 `/account` 页面（侧栏与移动端账号菜单「账号设置」入口）。
- **反馈邮件回复**：新增 `FeedbackReplyMail` 与 `replied_at` 迁移；后台 `resolve` 动作支持勾选「处理完成后邮件回复提交者」，发送失败只告警；反馈详情显示邮件回复时间。
- **测试**：新增 `AccountSecurityTest`（3 个用例），`FeedbackApiTest` 新增邮件回复用例；后端 51 个测试全量通过，前端 ESLint/Prettier/类型检查/构建通过。
- **发布流程**：v1.10.9 起 `npm run release` 已改为 `feature-vX.Y.Z` → `gh pr create` → 等待 PR 检查 → `gh pr merge --delete-branch` → 拉取 main → 打 tag 推送；`main` 已开启 GitHub 分支保护（必须 PR、必须通过后端/前端检查、管理员同样受约束、禁止强推与删除）。

## 2027-01-02 · 部署方式优化（CI 构建产物同步 ECS）与生产环境配置

- **问题**：v1.10.10 合并后，ECS 在部署脚本本地执行 `npm ci` + `next build` 期间整机失去响应（SSH banner 超时、站点与宝塔面板均无响应，约 10 分钟后自行恢复），部署任务被取消，线上仍是旧前端构建。
- **修复**：`frontend-check` 增加 `tar .next` + `upload-artifact@v7`；`deploy` job 下载 artifact 后 `scp` 到 ECS `/tmp/zhikao-web-next.tar.gz`；`scripts/deploy-prod.sh` 改为 `npm ci --omit=dev --prefer-offline` 并解压 CI 产物（无产物时才回退服务器本地构建，内存限制降为 1024MB）。
- **生产环境**：已在 ECS 的 `apps/api/.env` 配置真实 163 SMTP（`MAIL_*`，密钥只存服务器本地，已备份原 `.env`），新增 root crontab 每分钟执行 `php8.5 artisan schedule:run`（订阅提醒每日 09:00、反馈清理每日 03:30 生效）。

## 2027-01-02 · 题库治理（巡检服务 / 命令 / 后台页面）

- 新增 `App\Services\Quality\QuestionAuditService`：重复题干分组（含跨考试/跨年份克隆）、缺解析 / 未关联知识点 / 缺年份 / 缺章节统计、按考试覆盖率（题/知识点）与问题清单 CSV 导出。
- 新增 `php artisan questions:audit [--exam=ID] [--json] [--export=path.csv]`：表格输出摘要、覆盖率最低 Top 15 与重复题干 Top 10，支持 JSON 与 CSV 导出。
- 新增 Filament 页面「题库管理 → 题库巡检」（`App\Filament\Pages\QuestionAudit`）：按考试筛选、重新巡检、下载问题清单 CSV，展示汇总卡片、覆盖率表与重复题干 Top 20。
- 首次巡检（本地库）：75 场考试 6188 题、1552 知识点、平均 3.99 题/知识点、2764 组重复题干涉及 5553 题（主要为非会计考试 2026 题池克隆）；缺解析 / 缺知识点 / 缺年份 / 缺章节均为 0。
- 新增 `QuestionAuditTest`（3 个用例）；另外 v1.10.11 部署成功，线上 `/forgot-password`、`/account`、`/unsubscribe` 均返回 200，ECS 已配置真实 163 SMTP 与每分钟 `schedule:run`。

## 2027-01-02 · 非会计重点考试 2026 题池去克隆（第一批 9 场）

- 新增 `database/seeders/data/exams_2026/` 下 9 份独立编写的 2026 题池数据：教师资格、建造师、护士、执业医师、执业药师、经济师、社工、监理、造价；每场 30 题（22 单选 / 4 多选 / 4 判断），覆盖全部知识点，题干与 2027 题池完全不重复。
- 新增 `NonAccounting2026Seeder`（加入 `DatabaseSeeder`，在 `CatalogSyllabusYearsSeeder` 之后）：校验题型下限、知识点合法与全覆盖、跨年与题池内题干去重；替换 2026 题池（章节跟随知识点当前所在章节）并重建 2026 年摸底诊断卷 / 标准模拟卷展示卷。
- 新增 `NonAccounting2026SeederTest`（2 个用例、1226 断言）：校验 9 场考试 2026 题池独立、跨年 0 重复、题型下限、知识点全覆盖、展示卷仅含 2026 题、Seeder 幂等。
- 全库巡检：重复题干组 2764 → 2408、涉及题目 5553 → 4829；9 场重点考试内部跨年重复 0（剩余少量为 2027 题池跨考试同题干）。

## 2027-01-02 · 非会计考试 2026 题池去克隆（第二批 9 场）

- 新增 `database/seeders/data/exams_2026/` 第二批 9 份独立 2026 题池：注册安全工程师、注册消防工程师、注册建筑师、房地产估价师、注册城乡规划师、专利代理师、导游资格、演出经纪人员资格、船员资格（每场 30 题：22 单选 / 4 多选 / 4 判断，覆盖全部知识点，跨年 0 重复）。
- `NonAccounting2026Seeder::FILES` 扩至 18 场；测试改为按 FILES 动态校验幂等（2 个用例、2450 断言通过）。
- 全库巡检：重复题干组 2408 → 2057、涉及题目 4829 → 4127；18 场考试内部跨年重复均为 0。

## 2027-01-02 · 非会计考试 2026 题池去克隆（第三批 9 场）

- 新增第三批 9 份独立 2026 题池：执业兽医、注册验船师、新闻记者、广播电视播音员主持人、注册测绘师、注册核安全工程师、注册计量师、特种设备检验检测人员、勘察设计注册工程师（每场 30 题：22 单选 / 4 多选 / 4 判断，覆盖全部知识点，跨年 0 重复）。
- `NonAccounting2026Seeder::FILES` 扩至 27 场；`NonAccounting2026SeederTest` 2 个用例、3674 断言通过。
- 全库巡检：重复题干组 2057 → 1760、涉及题目 4127 → 3531；27 场考试内部跨年重复均为 0。

## 2027-01-02 · 非会计考试 2026 题池去克隆（第四批 9 场）

- 新增第四批 9 份独立 2026 题池：拍卖师、航空人员资格、母婴保健技术服务人员资格、核安全设备无损检验人员资格、核设施操纵人员资格、中国委托公证人资格（香港、澳门）、税务师、资产评估师、审计专业技术资格（每场 30 题：22 单选 / 4 多选 / 4 判断，覆盖全部知识点，跨年 0 重复）。
- `NonAccounting2026Seeder::FILES` 扩至 36 场；`NonAccounting2026SeederTest` 2 个用例、4898 断言通过。
- 全库巡检：重复题干组 1760 → 1447、涉及题目 3531 → 2903；36 场考试内部跨年重复均为 0。

## 2027-01-02 · 非会计考试 2026 题池去克隆（第五批 9 场）

- 新增第五批 9 份独立 2026 题池：房地产经纪专业人员职业资格、证券期货基金业从业人员资格、银行业专业人员职业资格、环境影响评价工程师、卫生专业技术资格、通信专业技术人员职业资格、翻译专业资格、统计专业技术资格、出版专业技术人员职业资格（每场 30 题：22 单选 / 4 多选 / 4 判断，覆盖全部知识点，跨年 0 重复）。
- `NonAccounting2026Seeder::FILES` 扩至 45 场；`NonAccounting2026SeederTest` 2 个用例、6122 断言通过。
- 部署工作流打包 `.next` 时排除 `.next/cache`，减小构建产物体积。
- 全库巡检：重复题干组 1447 → 1122、涉及题目 2903 → 2251；45 场考试内部跨年重复均为 0。

## 2027-01-02 · 非会计考试 2026 题池去克隆（第六批 9 场）

- 新增第六批 9 份独立 2026 题池：工程咨询（投资）、矿业权评估师、不动产登记代理、水利工程质量检测员、公路水运工程试验检测、设备监理师、认证人员、精算师、机动车检测维修（每场 30 题：22 单选 / 4 多选 / 4 判断，覆盖全部知识点，跨年 0 重复）。
- `NonAccounting2026Seeder::FILES` 扩至 54 场；`NonAccounting2026SeederTest` 2 个用例、7346 断言通过。
- 全库巡检：重复题干组 1122 → 762、涉及题目 2251 → 1526；54 场考试内部跨年重复均为 0。
