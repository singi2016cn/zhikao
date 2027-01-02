# AGENTS.md

本文件面向在此仓库工作的 AI 编码助手（也适合新加入的开发者快速上手）。

## 项目是什么

**知考 · 智能备考** —— 一个本地运行的考试备考系统，帮助学习者按考纲系统掌握知识点。
前台面向考生：**公开首页（按《国家职业资格目录》浏览考试分类 + 热门试卷）→ 个人中心（学习台）**，只保留学习闭环所需的能力；AI 模型配置全部收敛到管理后台。
**支持匿名体验**：不登录也能直接浏览、做题，学习记录按浏览器本地生成的 `guest_id` 归属（「保存在本浏览器」）；推荐登录 / 注册（邮箱 + 密码），登录瞬间自动把本浏览器的游客记录合并进账号，之后按账号保存做题历史、跨设备同步、针对性组卷。

```
管理后台（/admin）：考试/考纲/章节/知识点、国家职业目录（73 项）、题库（含 JSON 导入）、试卷与作答查看、AI 模型设置
前台学习闭环：
  选考试 → 模拟考试 / 练习教材章节 / 靶向薄弱点（组卷按掌握度动态生成）
   → 作答（自动保存进度）→ 交卷判分 → 掌握度更新（贝叶斯加权）+ SM-2 间隔重复
   → 错题本（连续答对 2 次自动移出）+ 本地诊断（+ 后台开启 AI 后的 AI 深度诊断）
   → 靶向组卷（按薄弱度 × 重要度 + 到期 + 错题排序）→ 下一轮
```

## 目录结构

```
.
├── AGENTS.md                 # 本文件
├── README.md                 # 快速开始与功能说明
├── package.json              # 根脚本：一键启动 / 构建 / 迁移
├── scripts/dev.mjs           # 同时启动 Laravel API 与 Next.js 前端
├── .agent/                   # 项目计划、约定与进度记录（给 AI 协作者看）
├── apps/
│   ├── api/                  # Laravel 13 · PHP 8.6 · PostgreSQL（JSON API + Filament 5 管理后台）
│   │   ├── app/Http/Controllers/Api/   # API 控制器（路由见 routes/api.php）
│   │   ├── app/Models/                 # Eloquent 模型
│   │   ├── app/Services/Ai/            # AiClient / PromptBuilder / OutlineService / QuestionGenService / AiAnalysisService
│   │   ├── app/Services/Learning/      # PaperService / GradingService / MasteryService / TargetingService / LocalAnalyzer / AttemptService / GuestMergeService
│   │   ├── app/Support/Presenter.php   # 统一响应组装（试卷 / 作答 / 报告）
│   │   ├── app/Support/Owner.php + OwnerContext.php  # 学习数据归属（登录用户 / 浏览器游客 / 公共桶）过滤与写入
│   │   ├── app/Http/Middleware/ResolveOwner.php      # 每个 API 请求解析 Bearer token 或 X-Guest-Id
│   │   ├── app/Filament/               # 管理后台：Resources（Exams/Chapters/KnowledgePoints/DirectoryItems/Questions/Papers/Attempts/Users）、Pages/AiSettings、Widgets、Support
│   │   ├── app/Support/Directory.php   # 职业目录树组装（目录条目 + 已上线考试摘要）
│   │   ├── app/Providers/Filament/AdminPanelProvider.php  # 后台面板（/admin，品牌「知考管理后台」）
│   │   ├── database/migrations/        # 表结构迁移
│   │   ├── database/seeders/           # DirectorySeeder（73 项目录 + 热度排名）+ DirectoryIntroSeeder（73 项考试介绍 + 最近一场考试信息）+ DemoUserSeeder + DemoExamSeeder + DemoActivitySeeder + CatalogExamSeeder（按热度上线 72 个目录项共 74 场目录配套考试，另含会计中级/高级 EXTRA_FILES，数据在 database/seeders/data/exams/*.php）+ AdminUserSeeder
│   │   └── tests/Feature/              # AdminPanelTest / UserHomeApiTest / AuthApiTest / CatalogExamProfilesTest
│   └── web/                  # Next.js 16（App Router）· React 19 · TypeScript · TanStack Query · Zustand
│       ├── next.config.ts    # /api/* 反向代理到 Laravel（API_ORIGIN）
│       └── src/
│           ├── app/          # 路由：page.tsx（公开首页 Landing）；login / register（账号页）；center/*（侧栏外壳）；run/[attemptId] 全屏做题；globals.css 全站样式
│           ├── views/        # 页面实现：Landing / Auth（登录+注册）/ Home / Study / Mock / Runner / Report / Mistakes / Mastery / Review
│           ├── components/   # Shell（个人中心侧栏布局）、Icon、ui.tsx（Ring/MasteryBar/Donut/Modal 等）
│           ├── hooks.ts      # TanStack Query hooks（useAuth / useGuestSummary / useHome / useExams / useCurrentExam / useDashboard / useAiSettings …）
│           ├── api.ts        # fetch 封装（同源 /api、自动附带 Bearer 与 X-Guest-Id）、getGuestId() 与 ApiError
│           ├── store.ts      # Zustand：当前考试、主题、toast、登录态（token / user）
│           ├── lib/          # constants（标签/颜色/预设）、format（时间/时长/百分比）
│           └── types.ts      # 与后端响应一一对应的 TS 类型
```

## 常用命令

```bash
# 前置：PostgreSQL 运行于 127.0.0.1:5432（FlyEnv 启动），数据库 zhikao / 用户 zhikao / 密码 zhikao
npm run dev            # 同时启动 API(8000) + Web(3000)
npm run dev:api        # 仅 Laravel：php apps/api/artisan serve --host=127.0.0.1 --port=8000
npm run dev:web        # 仅 Next.js：npm --prefix apps/web run dev
npm run typecheck:web  # tsc --noEmit
npm run build:web      # next build
npm run migrate        # php artisan migrate
npm run seed           # php artisan db:seed
npm run fresh          # migrate:fresh --seed（重置演示数据）
npm run lint:api       # Laravel Pint 代码风格检查（pint --test，与 CI 门禁一致）
npm run format:api     # Laravel Pint 自动修复代码风格（pint）
npm run lint:web       # 前端 ESLint 检查（eslint .）
npm run format:web     # 前端 Prettier 自动格式化（prettier --write .）
npm run format:check:web  # 前端 Prettier 格式检查
npm run release        # 一键发布：本地门禁检查（语法/Composer/Pint/后端测试/前端 ESLint+Prettier+类型检查+构建）→ 升版本 → commit → tag vX.Y.Z → 原子推送 GitHub（支持 --message / --bump）

# 后端测试（直连 zhikao 库 + DatabaseTransactions 回滚；zhikao 角色无 createdb 权限）
cd apps/api && DB_CONNECTION=pgsql DB_DATABASE=zhikao DB_USERNAME=zhikao DB_PASSWORD=zhikao DB_HOST=127.0.0.1 \
  php artisan test --filter='AdminPanelTest|UserHomeApiTest|AuthApiTest|CatalogExamProfilesTest'
```

访问：前台 http://127.0.0.1:3000 ，管理后台 http://127.0.0.1:8000/admin （默认 `admin@zhikao.local / zhikao123456`，env `ADMIN_EMAIL` / `ADMIN_PASSWORD`），API 健康检查 http://127.0.0.1:8000/api/health 。
前台演示账号（普通考生，带 4 份作答、掌握度与错题本）：`demo@zhikao.local / zhikao123456`，登录页不展示演示账号提示（可手动输入登录）；env `DEMO_EMAIL` / `DEMO_PASSWORD`。

## 后端约定（apps/api）

- **所有 API 路由在 `routes/api.php`，统一前缀 `/api`**，响应直接返回数组（Laravel 自动 JSON）。
- 业务异常：`DomainException` / `AiException` 在 `bootstrap/app.php` 统一转为 422 `{message, code}`；校验失败为标准 422 `{message, errors}`。
- **账号与数据归属（Owner 模型，改后端前必读）**：
  - 学习数据表 `attempts / papers / mistakes / kp_states` 都有可空 `user_id` 与 `guest_id`（迁移 `2026_12_31_235000_add_owner_to_learning_tables.php`）；唯一约束改为按归属的部分唯一索引（`*_owner_user_unique` / `*_owner_guest_unique`，Postgres 部分索引）。
  - 中间件 `App\Http\Middleware\ResolveOwner`（已 append 到 api 组，见 `bootstrap/app.php`）在每个 API 请求解析：`Authorization: Bearer <token>`（Sanctum `personal_access_tokens`，`User` 使用 `HasApiTokens`）→ `OwnerContext::$userId`；否则 `X-Guest-Id: <8~64 位字母数字-_>`（前端 localStorage 的 `zk-guest-id`）→ `guestId`；都没有则是公共桶（`user_id IS NULL AND guest_id IS NULL`，仅无身份请求可见，测试与遗留数据用）。
  - **所有对 `attempts / papers / mistakes / kp_states` 的查询与创建都必须经过 `App\Support\Owner`**：`Owner::scope(Attempt::where(...))`（支持 Builder 与 with() 闭包里的 HasMany/Relation）、创建时 `Owner::apply($model)`（注意 apply 只设属性，已 create 的要再 `save()`，或在 create 数组里 merge `Owner::context()->attributes()`）；单条资源用 `Owner::ensure($model)`（非本人 404）、`Owner::owns($model)`（如 `Presenter::paperSummary` 的 `is_owner`）；后台 Seeder/命令里用 `app(OwnerContext::class)->actingAs($user)` 指定归属。**新增查询漏掉 Owner::scope 会导致串数据。**
  - 论文/试卷可见性：`papers` 是「模板」——`GET /api/papers/{paper}`、`POST /api/papers/{paper}/start` 对任意持有 id 的人开放（首页热门卷就是官方公开展示卷）；`GET /api/exams/{exam}/papers` 列出「自己组过的卷 + 自己作答过的公开卷 + 官方公开展示卷（`user_id / guest_id` 均为空且 `meta.showcase === true`，`is_owner=false`）」；`DELETE /api/papers/{paper}` 官方展示卷一律 403（先判 `meta.showcase` 再 `Owner::ensure`），其余仅 `Owner::owns` 可删；`Presenter::paperSummary` 的 `is_owner` 对展示卷恒为 `false`。`attempts` 是私有的，查看 / 保存进度 / 交卷 / AI 诊断都要 `Owner::ensure`。
  - **初级会计 2027 正式大纲升级**（`Database\Seeders\JuniorAccounting2027Seeder`，数据 `database/seeders/data/junior_accounting_2027.php`，已注册在 `DatabaseSeeder` 中 `CatalogExamSeeder` 之后）：依据财政部会计司 2026-12-28 发布的《2027 年度初级会计专业技术资格考试大纲》与教材实际章节。幂等可重复执行（单独跑 `php artisan db:seed --class=JuniorAccounting2027Seeder --force`），**按实际教材章节重写为 19 章**：《初级会计实务》11 章（总论、会计基础、资产、负债、所有者权益、收入、费用、利润、财务报告、产品成本核算、政府会计基础）+《经济法基础》8 章（总论、会计法律制度、支付结算法律制度、税法概述及货物和劳务税法律制度、所得税法律制度、财产和行为税法律制度、税收征管法律制度、劳动合同与社会保险法律制度），替代早期 6 章整合结构；共 61 个 KP、161 题（2027 池含新增 4 题，每个 KP 均有 ≥1 题）。Seeder 内置旧 6 章结构识别与迁移（按题干关键词把原 36 个 KP 的 157 道题拆分映射到 61 个新 KP，保留原题与作答记录），并统一重写 2027/2026/2025 三个年份版本的 `chapter_notes`（19 章）与 `kp_notes`（61 个知识点）。覆盖官方调整：实务新增「会计核算的基本要求」（掌握）、删投资性房地产、存货减值改为「存货期末计量方法」、应付职工薪酬拆分为离职后福利（熟悉）与辞退福利和其他长期职工福利（了解）、删应付债券；经济法删「法的本质与特征」「个人所得税所得来源的确定」、新增「税收征管数字化」（熟悉）；暂不引入财会〔2026〕11 号新列报准则。6 张 showcase 展示卷原位更新（标题与 `05_accounting.php` `hot_papers` 严格一致，勿改标题以免测试失败），2027 两卷 100% 取自 2027 题库。`CatalogExamProfilesTest` 对初级会计按 19 章校验；`AccountingLevelsYearsTest` 有专门测试校验 19 章结构与 61 个知识点覆盖。
  - **中级 / 高级 / CPA 2027 大纲升级**（`Database\Seeders\Accounting2027UpgradeSeeder`，数据 `database/seeders/data/{accounting_intermediate_2027,accounting_senior_2027,cpa_2027}.php`，注册在 `DatabaseSeeder` 中 `JuniorAccounting2027Seeder` 之后）：幂等可重复执行（`php artisan db:seed --class=Accounting2027UpgradeSeeder --force`），按最新大纲重写教材讲义/年份版本、补充新增知识点与题目、原位更新 6 张展示卷；随后 `CatalogSyllabusYearsSeeder` 读取 `catalog_syllabus_batch8.php` 把三场考试章节按实际教材重写为 **中级 19 章**（中级会计实务 8 章 + 财务管理 6 章 + 经济法 5 章）、**高级 11 章**（对应 2027 大纲 11 部分：企业战略与财务战略、企业全面预算管理、企业风险管理与内部控制、企业投资融资/集团资金管理与并购重组、企业成本管理、企业并购、企业绩效评价、企业财务共享服务与业财融合、金融工具、企业合并与合并财务报表、行政事业单位财务与会计财务相关问题）、**CPA 28 章**（会计 6 章、审计 6 章、财务成本管理 4 章、税法 4 章、经济法 3 章、公司战略与风险管理 5 章），并刷新 2027/2026 版本的 `chapter_notes` 与 `kp_notes`（保留原版本标题/说明/变化要点）。依据：**高级会计**用财政部 2026-12-28 发布的 2027 正式大纲（第五部分成本管理新增「成本管理概念的转变」「战略成本管理的产生」；第十一部分将「财务共享服务」并入「业财融合」、新增「数智化转型」「可持续信息披露」；财会〔2026〕11 号新列报准则暂不引入）；**中级会计 / CPA** 2027 大纲截至 2027-01-01 尚未发布（预计 2027 年 4 月上旬 / 3 月前后），2027 版暂按最新 2026 年度大纲 + 现行有效法规口径更新（中级新增预算体系、筹资实务创新、双重股权结构、私募股权投资基金、期权投资、流动负债管理策略、国家出资公司特别规定、可持续信息披露等；CPA 新增可持续信息披露、AI 在会计审计领域的应用、企业可持续信息鉴证、非货币性资产交换/租赁/债务重组单列、增值税法新规、车辆购置税车船税印花税、平台型组织结构、数智化转型、可持续发展管理与 ESG 绩效衡量等），官方大纲发布后需再次校准。升级后中级 28 KP / 108 题、高级 31 KP / 108 题、CPA 32 KP / 108 题（2027 池 48 题；`CatalogSyllabusYearsSeeder` 将 2025 池并入后 2026 池 60 题，不再保留 2025 版本），三场考试各 4 张展示卷（2027/2026 × 诊断+标准）全部 100% 取自当年题库，默认/指定年份动态组卷同样纯年份。
  - **非会计重点考试 2026 题池去克隆**：`database/seeders/data/exams_2026/*.php` 存放独立编写的 2026 题池（行格式与 `data/exams` 的 `questions` 一致，不含 2027 题干），`Database\Seeders\NonAccounting2026Seeder`（已加入 `DatabaseSeeder`，在 `CatalogSyllabusYearsSeeder` 之后执行）负责校验（题型下限 22 单选 / 4 多选 / 4 判断、知识点合法且全覆盖、跨年与题池内题干去空白转小写后 0 重复）并替换 2026 题池、重建 2026 年摸底诊断卷与标准模拟卷。当前覆盖 54 场：第一批 9 场（教师资格、建造师、护士、执业医师、执业药师、经济师、社工、监理、造价）；第二批 9 场（安全工程师、消防工程师、建筑师、房地产估价师、城乡规划师、专利代理师、导游、演出经纪、船员）；第三批 9 场（执业兽医、验船师、新闻记者、播音主持、测绘师、核安全工程师、计量师、特种设备检验、勘察设计工程师）；第四批 9 场（拍卖师、航空人员、母婴保健、无损检验、核设施操纵、委托公证人、税务师、资产评估师、审计师）；第五批 9 场（房地产经纪、证券期货基金、银行从业、环评工程师、卫生技术、通信工程师、翻译资格、统计师、出版资格）；第六批 9 场（工程咨询、矿业权评估师、不动产登记代理、水利检测员、试验检测、设备监理师、认证人员、精算师、机动车检测维修）（法考此前已单独去重）；每场 2026 题池 30 题（22/4/4），覆盖全部知识点，跨年 0 重复。全库巡检（第六批后）：重复题干组 762、涉及题目 1526。注意：章节可能按实际大纲重排，题目 `chapter_id` 跟随首个知识点当前所在章节。生产环境部署后需手动执行一次 `php8.5 artisan db:seed --class=NonAccounting2026Seeder --force`。测试见 `NonAccounting2026SeederTest`。
  - **题库巡检（只读质量报告）**：`App\Services\Quality\QuestionAuditService::report(?int $examId)` 统计重复题干（题干去空白并转小写后分组，含跨年份 / 跨考试克隆）、缺解析、未关联知识点、缺年份、缺章节，以及按考试的题量 / 知识点覆盖率（`avg_per_kp` 升序）；命令 `php artisan questions:audit [--exam=ID] [--json] [--export=path.csv]` 输出表格 / JSON / 带 BOM 的问题清单 CSV；管理后台「题库管理 → 题库巡检」（`App\Filament\Pages\QuestionAudit`，视图 `resources/views/filament/pages/question-audit.blade.php`）可筛选考试、重新巡检并下载 CSV。测试见 `QuestionAuditTest`。2027-01-02 本地库巡检结果：75 场考试 6188 题、1552 知识点、平均 3.99 题/知识点、2764 组重复题干涉及 5553 题（主要为非会计考试 2026 题池克隆），缺解析 / 缺知识点 / 缺年份 / 缺章节均为 0；去克隆与题量深度见路线图 2.1 / 2.2。
  - **用户反馈（本地闭环，不同步 GitHub）**：前台全站右下角悬浮「建议 / Bug 反馈」按钮（`apps/web/src/components/FeedbackWidget.tsx`，挂载在 `providers.tsx`），点击后用 `html-to-image` 自动截取页面快照（通过 filter 排除 `.feedback-widget-root` 自身），支持用户再上传多张截图（前端 canvas 压缩），提交 `multipart/form-data` 到 `POST /api/feedback`（`FeedbackController`，`throttle:10,1`，校验 `type in suggestion,bug`、`description 4~3000`、`images.* image mimes:jpg,jpeg,png,webp max:2048` 最多 5 张）。反馈落 `feedbacks` 表（迁移 `2027_01_01_120200`，模型 `App\Models\Feedback`，注意表名显式指定 `$table = 'feedbacks'` 因英文 feedback 不可数），归属 `user_id` / `guest_id` 取自 `OwnerContext`，截图存 `public` 磁盘 `feedbacks/YYYYm` 目录（需 `php artisan storage:link`，删除反馈模型时自动删文件），`context` JSON 白名单过滤保存 URL/path/UA/视口/主题/考试/最近 JS 报错。管理后台 `Feedbacks` 资源（Filament「系统」分组，侧栏角标显示未完结数量）支持查看完整描述、截图大图与上下文、「还原现场（原页面）」/「在本地环境还原」（取 `context.path` 拼 `WEB_APP_URL`，默认 `http://127.0.0.1:3000`）和状态流转（open → processing → resolved，支持修复说明 `admin_note` 与重新打开）。`resolve` 动作在提交者 `contact` 是合法邮箱时显示「处理完成后邮件回复提交者」勾选项（默认勾选），发送 `App\Mail\FeedbackReplyMail`（视图 `resources/views/mail/feedback-reply.blade.php`，含原反馈与处理说明）并记录 `feedbacks.replied_at`（迁移 `2027_01_02_000100_add_replied_at_to_feedbacks_table.php`）；发送失败只告警不阻塞状态更新。命令 `php artisan feedback:prune [--days=180]` 清理超期的已处理反馈记录（同步删除截图）与 `feedbacks/` 下未被引用的孤儿截图（仅清理超过 1 天的文件），已注册每日 03:30 定时任务。测试见 `FeedbackApiTest`。
  - 账号接口（`AuthController`，`AuthApiTest` 覆盖）：`POST /api/auth/register`（`name? / email / password / password_confirmation / guest_id?` → `{token, user, merged}`，201）、`POST /api/auth/login`（`email / password / guest_id?` → 同上）、`POST /api/auth/logout`（删当前 token）、`GET /api/auth/me`（无效 / 无 token 返回 `{user: null}`）、`GET /api/auth/guest-summary`（当前游客的 `{attempts, papers, mistakes, kps, last_attempt_at}`，登录页「将自动合并」提示用）；login / register 有 `throttle:60,1`。
  - **游客进度合并** `GuestMergeService::merge($userId, $guestId)`（在 register / login 带 `guest_id` 时于事务内执行）：`attempts` 直接改归属（若用户在同一份试卷已有进行中作答，丢弃游客那份未完成的）；`papers` 随之归属，空壳删除；`mistakes` 同题累加 `wrong_count`、合并 `history`、任一未攻克则保持 open；`kp_states` 合并 `recent` 后按 `MasteryService::computeMastery` 重算掌握度、连续答对取合并后末尾连续正确次数、`srs` 取最近练习的一份；返回 `{attempts, papers, mistakes, kp_states}` 统计。
- **我的学习清单（工作台只展示想学的考试）**：新表 `exam_interests`（迁移 `2027_01_01_140000_create_exam_interests_table.php`，模型 `ExamInterest`，字段 `user_id / guest_id / exam_id / click_count / last_clicked_at`，按归属部分唯一索引；同样走 `Owner::scope()` / `Owner::apply()`，游客记录在 `GuestMergeService::merge()` 中按考试合并点击次数与最近点击时间并入账号）。接口：`GET /api/my-exams` 返回清单内考试摘要（含 `last_clicked_at / click_count`，按最近点击倒序）；`POST /api/exams/{exam}/study-click` 记录一次「开始学习」点击（首次加入清单 201、再次点击累加次数 200）；`DELETE /api/my-exams/{exam}` 移出清单。前台首页点击任意考试的「开始学习」或开始热门卷都会调用 `study-click`；`useCurrentExam()` 改为基于 `useMyExams()`，清单为空时个人中心展示「还没有添加想学习的考试」引导页（可直接一键添加热门考试或跳转 `/#directory`），侧栏「当前考试」下拉也只列出清单内考试并提供「添加想学的考试」入口；演示账号在 `DemoActivitySeeder` 中已加入软考中级。
- `GET /api/home`（`HomeController::show`）：首页数据 `{exams, hot_papers, stats, directory}`；`exams` 与 `GET /api/exams` 都按考试所挂目录项的热度排名排序（`leftJoin directory_items`，`popularity IS NULL` 排最后，同排名按 `exams.id`）。**热门试卷只取 `meta.showcase === true` 的公开卷**（`kind in (mock, standard, diagnostic)`，先取最近 120 张，按 `exam_id` 分组每场考试只留最新一张，再按考试热度取前 6，含 `hot_score` 与 `exam` 摘要）——用户自己生成的卷不会进入首页热门；`hot_papers` 上的 `latest_submitted / active_attempt` 与 `exams[].mastery_avg / attempts_count` 都按当前请求的归属者计算（游客看到自己的，登录后看到账号的）；首页只展示官方展示卷。
- **国家职业资格目录**（`GET /api/directory` 与 `/api/home` 的 `directory`，由 `App\Support\Directory::payload()` 组装）：
  - 数据表 `directory_items`（迁移 `2026_12_31_230000_create_directory_items_table.php`，模型 `DirectoryItem`）：`track`（`tech` 专业技术人员 / `skill` 技能人员）、`seq` 目录序号、`qualification_type`（`admission` 准入类 / `evaluation` 水平评价类）、`name`、`department` 实施部门、`subitems` 子项 JSON、`note` 备注、`sort`、`popularity`（报考热度排名，smallint 可空，1 = 最热门，迁移 `2027_01_01_000000_add_popularity_to_directory_items_table.php`）；唯一键 `(track, seq)`。
  - 内容为《国家职业资格目录（2021年版）》全量 73 项（专业技术 60 = 准入 33 + 水平评价 27（含 2026 年新纳入的养老服务师）；技能人员 13 = 准入 12 + 水平评价 1（消防和应急救援人员，拟调整为准入类）），全部写在 `database/seeders/DirectorySeeder.php::ITEMS`；热度排名写在同文件 `POPULARITY`（顺序即排名，`"track:seq"` 列表覆盖 73 项，1..73 连续无重复）。改目录或热度只改这里再跑 `php artisan db:seed --class=DirectorySeeder`。
  - **考试介绍与最近一场考试信息**（迁移 `2027_01_01_130000_add_intro_and_schedule_to_directory_items_table.php`）：`directory_items.intro` JSON `{tagline, summary, facts:{项目:内容}, tips:[]}` 与 `directory_items.schedule` JSON `{year, title, registration, exam_date, exam_start(YYYY-MM-DD，仅官方已确认时填，用于前台倒计时), note, source, updated_at}`；`Directory::payload()` 每项直接输出 `intro` / `schedule`。数据由 `DirectoryIntroSeeder` 写入（数据 `database/seeders/data/directory_intros.php` 人工整理 29 个重点分类：会计、CPA、税务师、教资、法考、建造师、护士、卫生资格、经济师、软考等；其余条目按目录字段生成通用介绍与「待官方公布」安排），幂等可重跑 `php artisan db:seed --class=DirectoryIntroSeeder --force`；后台 `DirectoryItemForm` 新增「考试介绍与最近一场考试」区块可在线编辑。信息截至 2027-01-01，官方未公布的日期写「预计/待公告」并注明来源。
  - **邮箱订阅**（迁移 `2027_01_01_130100_create_exam_subscriptions_table.php`，模型 `ExamSubscription`）：`POST /api/subscriptions`（`throttle:10,1`，公开无需登录）body `{email, directory_item_id, exam_id?, source?}`，邮箱小写去空格；`exam_id` 可选但必须属于该 `directory_item_id`（否则 422 `exam_id`）；同分类+方向+邮箱重复提交幂等返回 200 `{ok:true, already:true, message, subscription}`（首次 201 `already:false`），`status` 为 `active / unsubscribed`。管理后台 `Subscriptions` 资源（「系统」分组，列表/筛选分类与状态/搜索邮箱/删除，侧栏角标显示订阅中数量）用于查看订阅名单。
  - **订阅邮件闭环**（迁移 `2027_01_02_000000_add_notifications_to_exam_subscriptions_table.php`，字段 `unsubscribe_token` 唯一退订令牌 / `notified_events` 已提醒事件 / `last_notified_at`）：首次订阅（或退订后重新订阅）同步发送确认邮件 `App\Mail\ExamSubscriptionMail`（视图 `resources/views/mail/exam-subscription.blade.php`），重复提交不重发；`GET/POST /api/subscriptions/unsubscribe`（`token`，`throttle:30,1`）供前台 `/unsubscribe` 页面查询与确认退订；命令 `php artisan subscriptions:notify [--days=14] [--dry-run]` 扫描 `status=active` 且 `directory_items.schedule.exam_start` 在 N 天内（默认 14 天）的订阅，发送考试提醒并按 `{exam_start}:{days}` 事件幂等去重（同一节点只发一次），已在 `routes/console.php` 注册每日 09:00 定时任务。邮件配置只放 `apps/api/.env`（`MAIL_MAILER=smtp` 等，`.env.example` 只有占位符）；`WEB_APP_URL` 用于拼接邮件中的退订链接（本地默认 `http://127.0.0.1:3000`，生产需设为前台域名）。测试见 `SubscriptionMailTest`。
  - **账号找回与注销闭环**：`POST /api/auth/forgot-password`（`throttle:10,1`，邮箱小写去空格；无论邮箱是否存在都返回同样的成功提示避免枚举账号；存在时通过 `Password::broker()->createToken` 生成令牌并发送 `App\Mail\PasswordResetMail`，链接指向 `/reset-password?token=...&email=...`，默认 60 分钟有效）；`POST /api/auth/reset-password`（校验令牌与确认密码，更新密码、清空该账号所有 Sanctum 登录令牌）；`DELETE /api/account`（需登录且校验当前密码，事务内删除 `attempts / papers / mistakes / kp_states / exam_interests` 中该用户的记录、同邮箱 `exam_subscriptions`、登录令牌与账号本身）。前台新增 `/forgot-password`、`/reset-password`、`/account` 页面（登录页密码栏有「忘记密码？」入口，侧栏与移动端账号菜单有「账号设置」入口，账号页可注销账号）。注册邮箱验证尚未启用。测试见 `AccountSecurityTest`。
  - `exams.directory_item_id` 可空外键（`nullOnDelete`）关联目录项；`Directory::payload()` 输出 `{edition, note, stats:{total,tech,skill,admission,evaluation,online}, tracks:[{key,name,count,types:[{key,name,count,items:[{id,seq,name,department,type,type_label,track,track_label,subitems,note,popularity,is_hot,exam,exams}]}]}]}`，其中 `exam` 是挂在该目录项下的第一个 `examSummary`（无则 `null`，前台据此标记「已上线 / 筹备中」），`is_hot = popularity !== null && popularity <= Directory::HOT_LIMIT`（`HOT_LIMIT = 10`）。`Presenter::examSummary` 含 `directory_item_id`。
- **全考试双年份版本与实际大纲章节重写**（`Database\Seeders\CatalogSyllabusYearsSeeder`，数据 `database/seeders/data/catalog_syllabus_batch1.php` ~ `catalog_syllabus_batch8.php`，注册在 `DatabaseSeeder` 中 `Accounting2027UpgradeSeeder` 之后）：幂等可重复执行（`php artisan db:seed --class=CatalogSyllabusYearsSeeder --force`）。全部 75 场考试均已按实际大纲/教材章节重写，**不再有 6 章整合结构的考试**（共 713 章）。
  - **年份统一为 2027 / 2026 两年**（不再保留 2025 历史）：全部 75 场考试 `syllabus_editions` 只含 2027 与 2026 两个版本（含 `chapter_notes` 与全部 KP 的 `kp_notes`）；2027 年度官方大纲未发布的考试按 2026 最新大纲口径编写并在 `note` / `changes` 标注「2027 大纲尚未发布，暂按 2026 版备考」。会计四场原 2025 版本已移除，2025 题目并入 2026 题池（保留题目与知识点关联）。
  - **题目年份池**：非会计考试现有题库标记为 2027，并克隆生成 2026 对照题库（同题干、同知识点，保证两年题池均满足标准卷 22 单选 / 4 多选 / 4 判断下限）；`questions.year` 不再有 null。
  - **官方展示卷**：每场考试统一 4 张公开年份展示卷（2027/2026 × 摸底诊断/标准模拟，标题 `{short_name} · {年份} 摸底诊断卷/标准模拟卷`），均 100% 取自当年题库；旧年份/无年份展示卷无作答则删除、有作答则降级为普通试卷保留历史。首页热门试卷仍每场取最新一张。
  - **第一批实际章节重写**（热度 #1~#10 非会计重点考试，`catalog_syllabus_batch1.php`）：教师资格 11 章、法律职业资格 15 章、建造师 12 章、护士执业资格 9 章、执业医师 10 章、执业药师 8 章、经济专业技术资格 10 章、社会工作者 10 章（原均为 6 章）；按 `kp_map` 把现有知识点与题目归位到实际章节，每个章节均有知识点与题目。初级会计已为 19 章，软考中级为 23 章。
  - **法考章节与题库升级**（`Database\Seeders\LegalExamUpgradeSeeder`，数据 `database/seeders/data/legal_exam_2027.php`，注册在 `Accounting2027UpgradeSeeder` 之后、`CatalogSyllabusYearsSeeder` 之前）：按法考客观题 15 个科目重写章节（习近平法治思想、法理学、宪法、中国法律史、刑法、民法、刑事诉讼法、民事诉讼法、行政法与行政诉讼法、商法、经济法、国际法、国际私法、国际经济法、司法制度和法律职业道德）；知识点由 23 个扩充至 **57 个**（新增 34 个，全部有配套题目）；**2027 题池 79 题（62 单/10 多/7 判，保留原 39 题 + 新增 40 题）、2026 题池 74 题（57 单/8 多/9 判，全部为新题）**，共 153 题且全库题干无重复（修复原 2026 克隆题池与 2027 题干完全重复的问题）；判断题统一 A 正确/B 错误格式。`CatalogSyllabusYearsSeeder` 随后刷新 2027/2026 年份说明与 4 张纯年份展示卷。测试见 `CatalogSyllabusYearsTest::test_legal_exam_has_no_duplicate_questions_and_complete_knowledge_points`。
  - **第二批实际章节重写**（热度 #11~#20，`catalog_syllabus_batch2.php`）：监理工程师 9 章、造价工程师 8 章、注册安全工程师 10 章、注册消防工程师 10 章、注册建筑师 8 章、房地产估价师 8 章、注册城乡规划师 8 章、专利代理师 8 章、导游资格 8 章、演出经纪人员资格 8 章。
  - **第三批实际章节重写**（热度 #21~#30，`catalog_syllabus_batch3.php`）：船员资格 7 章、执业兽医资格考试 9 章、注册验船师 7 章、新闻记者职业资格 9 章、广播电视播音员主持人资格 8 章、注册测绘师 8 章、注册核安全工程师 9 章、注册计量师 8 章、特种设备检验检测人员资格 9 章、勘察设计注册工程师 8 章。
  - **第四批实际章节重写**（热度 #31~#40，其中 #38 软考中级原为 23 章，`catalog_syllabus_batch4.php`）：拍卖师 8 章、航空人员资格 9 章、母婴保健技术服务人员资格 9 章、核安全设备无损检验人员资格 9 章、核设施操纵人员资格 8 章、中国委托公证人资格（香港、澳门）7 章、税务师 7 章、资产评估师 8 章、审计专业技术资格 8 章。
  - **第五批实际章节重写**（热度 #41~#50，`catalog_syllabus_batch5.php`）：房地产经纪专业人员 8 章、证券期货基金业从业人员 9 章、银行业专业人员 8 章、环境影响评价工程师 9 章、卫生专业技术资格 9 章、通信专业技术人员 9 章、翻译专业资格 8 章、统计专业技术资格 9 章、出版专业技术人员 8 章、工程咨询（投资）专业人员 9 章。
  - **第六批实际章节重写**（热度 #51~#60，`catalog_syllabus_batch6.php`）：矿业权评估师 9 章、不动产登记代理专业人员 8 章、水利工程质量检测员 8 章、公路水运工程试验检测人员 9 章、设备监理师 8 章、认证人员 8 章、精算师 8 章、机动车检测维修人员 8 章、文物保护工程从业资格 8 章、养老服务师 8 章。
  - **第七批实际章节重写**（热度 #61~#70，技能人员类，`catalog_syllabus_batch7.php`）：消防设施操作员 9 章、特种作业人员 9 章、安全保护服务人员 7 章、特种设备安全管理和作业人员 9 章、建筑施工特种作业人员 8 章、健身和娱乐场所服务人员 9 章、消防和应急救援人员 9 章、航空运输服务人员 9 章、道路运输从业人员 8 章、危险货物化学品运输从业人员 9 章。
  - **第八批实际章节重写（收尾）**（热度 #71~#73 + 会计三场，`catalog_syllabus_batch8.php`）：轨道交通运输服务人员 12 章、焊工 11 章、家畜繁殖员 11 章、注册会计师 28 章、中级会计专业技术资格 19 章、高级会计专业技术资格 11 章。Seeder 通过 `glob('catalog_syllabus_batch*.php')` 自动合并全部批次，并已覆盖全部 73 个目录分类与会计各层级。
- **按热门顺序批量上线考试**（`CatalogExamSeeder`）：每个考试一份数据文件 `database/seeders/data/exams/NN_xxx.php`，返回 `directory => [track, seq]`、`exam => [name, short_name, category, description, duration_min, pass_ratio, color]`、`syllabus_editions`（可选，按年份的大纲/教材版本：`[[year, label, note, changes, chapter_notes => [章节名=>说明], kp_notes => [知识点名=>讲义]]]`，首个为最新年份，默认推荐）`syllabus => [[name, description, kps => [[名称, 概要, 重要度1-3], ...]], ...]`、`questions => [[章节下标(0-based), [知识点名称...], single|multiple|judge, 难度1-5, 题干, 选项数组|null, 答案数组, 解析, year(可选整数)]]`（每题可选第 9 个元素 `year` 标注适用/真题年份）、`hot_papers => [[kind, title, minutes, year(可选)], ...]`。
  - `CatalogExamSeeder::FILES` 要求一个目录项只出现一次且顺序与目录热度一致；同一目录项下的细分等级（如会计中级 `74_accounting_intermediate.php`、会计高级 `75_accounting_senior.php`）放在 `CatalogExamSeeder::EXTRA_FILES`（`run()` 在 `FILES` 之后导入，不纳入 FILES 的目录唯一性/热度递增断言）。`FILES`/`EXTRA_FILES` 创建考试时已存在同名 `exam.name` 则跳过（幂等）。seedQuestions 会严格校验章节 / 知识点 / 题型 / 选项 / 答案，数据有误直接抛 `RuntimeException` 指明文件与题号。多选题的 `kps` 只能填同一章节下的知识点名称。
  - 展示卷通过 `PaperService::pickFromBank/orderQuestions/createPaper` 按 `defaultCounts` 自动抽题（diagnostic 20 题 40 分 25 分钟；standard 30 题 60 分 45 分钟），创建前 `OwnerContext::reset()` 落在公共桶且 `meta.showcase = true`；`hot_papers` 带 `year` 时写入 `papers.year` 并优先抽同年题。前端展示卷带「官方」徽章、不可删除。
  - **年份维度实现**：`questions.year`（题目年份标签）与 `papers.year`（试卷年份）可空，均有 `(exam_id, year)` 索引。`PaperService::pickFromBank` 支持 `opts['year']`（同年题打分 +10 优先，同年不足跨年份补足）；`PaperService::defaultQuestionYear` 返回题库最大 `questions.year`；`PaperController@store` 对带年份题库且未传 `year` / `any_year` 的非错题、非复习卷默认按最新年份抽题，`?year=` 可过滤试卷列表，`any_year=true` 表示跨年份组卷。`Presenter::examDetail($exam, ?int $year)` 默认返回最新版本大纲/教材（`summary` 取该年 `kp_notes` 覆盖值，无覆盖回退原 `summary`，并返回 `syllabus_years / default_year / selected_year / syllabus_edition` 及章节 `year_note`），`ExamController@show` 支持 `?year=`。切换年份共享 `chapters / knowledge_points / kp_states`，掌握度跨年份保留。
- `GET /api/dashboard?exam_id=`（`DashboardController::show`）：个人中心数据；`today = {questions, papers, kinds, accuracy}` —— `kinds` 是今天已提交试卷的卷型数组，个人中心「今日计划」三张卡片的完成态依赖它（靶向训练看 `targeted`，复习看 `review`，错题看 `mistake`），不要再用 `today.papers > 0` 判断。
- 所有 AI 调用走 `App\Services\Ai\AiClient`：
  - OpenAI 兼容 `/chat/completions`，预设 deepseek / qwen / openai / siliconflow / zhipu / custom；
  - 配置优先级：数据库 `settings.key='ai'` > `.env`（AI_PROVIDER / AI_BASE_URL / AI_API_KEY / AI_MODEL / AI_TEMPERATURE）；
  - **配置入口只有管理后台 `/admin/ai-settings`**（`App\Filament\Pages\AiSettings`，写 `Setting::setValue('ai', [...])`，key 留空沿用旧值）；`GET /api/settings/ai` 只返回 `configured` 等非敏感字段与明文 key 脱敏，不向前台暴露编辑入口；
  - 后台接口 `AiController` 仍保留 `direct / prompt / import` 三模式（兼容旧调用），但前台只使用 `direct`（`source: 'hybrid'`）。
  - **管理类 API 鉴权**：`PUT /api/settings/ai`、`POST /api/settings/ai/test`、`POST /api/ai/outline`、`GET /api/export` 统一包在 `admin.api` 中间件组（`App\Http\Middleware\EnsureAdmin`，别名在 `bootstrap/app.php` 注册）：游客 401、非管理员 403、仅 `is_admin=true` 的 Bearer Token 可用；`GET /api/settings/ai` 仍公开供前台判断 `configured`。`GET /api/export` 采用分块流式输出避免整库题目一次性占满内存。
  - **AI 限流与用量统计**：组卷 `POST /exams/{exam}/papers` `throttle:60,1`、`POST /exams/{exam}/papers/ai` `throttle:30,1`、`POST /attempts/{attempt}/ai-analysis` 与 `POST /api/ai/outline` `throttle:20,1`；`App\Support\AiUsage` 在 `AiClient::chat` 成功/失败时按天累加调用次数到 `settings.key='ai_usage'`（保留 30 天，只记次数不记内容），后台 AI 配置页显示今日与近 30 天调用统计。
- 组卷 `PaperController::createPaper` 的降级策略：
  - `source=fresh`（纯 AI）未配置 AI 时报 `AiException('ai_not_configured', 'AI 命题尚未开启，请联系管理员在后台配置模型服务。')`；
  - `source=hybrid`（题库优先 + 缺口 AI 补足）未配置 AI 时**静默降级为纯题库**；调用 AI 抛 `AiException` 时也保留题库部分继续；
  - 题库为空时报 `DomainException('题库中暂无符合条件的题目，请稍后再试或更换练习范围。')`；`meta.source` 如实记录 `bank / hybrid / ai`；
  - 前台所有组卷请求固定 `source: 'hybrid'`，用户无需也不应选择出题来源。
- 题型与分值：`single` 2 分、`multiple` 3 分、`judge` 1 分、`short` 10 分（`PaperService::SCORE_RULE`）。
- 分卷类型 `kind`：`diagnostic / standard / targeted / mock / chapter / mistake / review`（默认题量与时长见 `PaperService::defaultCounts/defaultDuration/templates`）。
- 掌握度算法在 `MasteryService`：贝叶斯先验（1.6 × 24%）+ 30 天半衰期；等级阈值：未学习(<1 次) / 薄弱(<50) / 巩固中(<70) / 熟悉(<85 或连对<2) / 已掌握。
- 间隔重复 `nextSrs`：间隔表 [1,3,7,15,30,60] 天 × ease/2.5，答错 12 小时后到期。
- 靶向排序 `TargetingService::priorities`：`(未学 0.42 | (1-掌握/100)+0.1) × 重要度权重 + 到期 0.22 + 错题 min(0.24, 0.08×n)`。
- 组卷 `PaperService::pickFromBank` 加权抽题：新鲜度 + 章节均衡 `1.35/(1+n)` + 知识点权重 + 错题 + 难度偏好 + 随机。
- 交卷 `GradingService::submit`：判分 → 逐题更新每个 kp 的掌握度 → 更新题目使用次数 → 维护 `mistakes`（错→open/streak=0；对且 `resolve_streak>=2`→mastered）→ 写 `analysis` 与 `question_errors`。
- 表结构见 `database/migrations/2026_12_31_000001_create_zhikao_tables.php`、`2026_12_31_220707_add_is_admin_to_users_table.php`、`2026_12_31_230000_create_directory_items_table.php`、`2026_12_31_235000_add_owner_to_learning_tables.php`、`2027_01_01_000000_add_popularity_to_directory_items_table.php` 与 Sanctum 的 `*_create_personal_access_tokens_table.php`：`exams, chapters, knowledge_points, questions, question_knowledge_point, papers, attempts, mistakes, kp_states, settings, users, personal_access_tokens, directory_items, jobs…`。改表请新增迁移，不要改历史迁移。
- 演示数据：`DirectorySeeder`（国家职业资格目录 73 项 + `popularity` 热度 1..73）、`DemoUserSeeder`（演示考生 `demo@zhikao.local`）、`DemoExamSeeder`（软考中级 · 23 章 74 知识点 71 题，`directory_item_id` 指向「计算机技术与软件专业技术资格」第 36 项）、`DemoActivitySeeder`（以 `OwnerContext::actingAs(演示账号)` 生成：诊断卷/靶向卷/标准卷 3 次历史作答 + 1 份未作答全真模拟卷「全真模拟卷 · 考前冲刺」+ 1 份已答 5/12 的待完成靶向卷 + 到期复习；其中诊断 / 标准 / 全真模拟三张卷 `meta.showcase = true` 供首页热门展示）、`CatalogExamSeeder`（`FILES` 72 项覆盖目录 73 项中除软考中级外的 72 项，加 `EXTRA_FILES` 2 项为同一「会计专业技术资格」目录项 tech:38 下的中级/高级会计，故目录项上线 72 个对应 74 场目录考试；连同软考中级共 **75 场考试 / 713 章 / 1552 知识点 / 6188 题（2027 池 3105 / 2026 池 3046；法考单独扩充至 153 题）/ 300 张公开年份展示卷（75 场 × 4 张）**，全部考试均有 2027 / 2026 双年份版本与展示卷（2027/2026 各 1 摸底 + 1 标准，无 2025 历史）；题量分别为初级 161 题（19 章 / 61 KP）、中级 108 题（6 章 / 28 KP）、高级 108 题（6 章 / 31 KP）、CPA 108 题（6 章 / 32 KP），其余考试为 2027/2026 双年份题池（原题克隆为两年），所有展示卷均 100% 取自当年题库；第一批重点考试已按实际大纲重写章节（教资 11 / 法考 8 / 建造师 12 / 护士 9 / 医师 10 / 药师 8 / 经济师 10 / 社工 10），目录 `online = 73`；`05_accounting.php` 名称已正名为「初级会计专业技术资格」，`AdminUserSeeder`（管理员）。`DatabaseSeeder` 按此顺序调用。新访客 / 新注册用户看到的是干净状态（掌握度 0、无试卷记录），登录演示账号即可看到完整演示记录。

## 管理后台（Filament 5，/admin）

- 访问控制：`User implements FilamentUser`，`canAccessPanel` 仅 `is_admin === true`；非管理员访问返回 403；`admin` 面板在 `AdminPanelProvider` 配置（path `admin`，brandName「知考管理后台」，Rose/Stone 配色，导航组：题库管理 / 试卷与作答 / 系统）。
- 资源（`app/Filament/Resources`）：
  - `DirectoryItems`（导航「国家职业目录」）：只读列表 + 编辑页（`ListDirectoryItems` / `EditDirectoryItem`，`canCreate()` 为 false，不提供删除）；表格显示序号、名称（description 为实施部门）、大类、资格类别、热度排名（如 `#1`，前 10 为 danger 并标注「热门」）、已上线考试数（`counts('exams')`），可按大类 / 资格类别筛选与搜索；表单可改 `track/seq/qualification_type/name/department/subitems(TagsInput)/note/sort/popularity`；
  - `Exams`（含 `ChaptersRelationManager`、`PapersRelationManager`；`ExamForm` 有「对应国家职业资格」`directory_item_id` 下拉，`ExamInfolist` / `ExamsTable` 展示所属目录项）、`Chapters`、`KnowledgePoints`；
  - `Questions`：`QuestionForm`（单选/多选/判断/简答，选项与答案随题型联动）、`QuestionInfolist`、`QuestionsTable`、`ListQuestions` 的 `importJson` 批量导入 Action；工具类 `app/Filament/Support/{Options, QuestionPayload, QuestionImporter}`；
  - `Papers`：只读 `View/List` + `PaperInfolist`（展示题目构成等，不允许后台手动组卷）；
  - `Attempts`：`AttemptsTable` 新增「作答者」列（用户昵称 / 游客前 8 位 / 公共），`AttemptInfolist` 展示作答者（昵称 · 邮箱 / 游客 / 公共）与逐题明细 table；
  - `Users`：用户管理（管理员与前台注册用户都在这张表，`is_admin` 区分；前台注册用户 `is_admin=false` 不能进后台）。
- 自定义页 `app/Filament/Pages/AiSettings.php`：表单 statePath `data`，`save()` 写 `settings.ai`，`testConnection()` 调 `AiClient::test`，`statusLine()` 显示当前生效来源。
- 数据看板 Widgets：`OverviewStats`（StatsOverview，首卡「考试与题库」值为 `$examCount.' 场'`）、`AttemptTrendChart`（bar+line）、`MasteryDistribution`（doughnut）、`RecentAttempts`（TableWidget）。**四个 Widget 与两个 RelationManager 都设置了 `protected static ?bool $isLazyLoaded = false;`**，确保服务端直出内容；新增同类组件请沿用。
- 后台测试：`tests/Feature/AdminPanelTest.php`（9 tests：访问控制、页面渲染、各题型创建、编辑同步知识点、JSON 导入、AI 设置保存/不回传明文 key/留空沿用旧 key、作答明细渲染、目录列表检索 + 编辑（含热度排名）+ 考试绑定目录项）；`tests/Feature/UserHomeApiTest.php`（4 tests：`/api/home` 结构、热门试卷 kind 限定、目录 73 项完整性与软考挂接、hybrid 降级与 runner 不下发答案、热门试卷仅 showcase 且记录访客本人作答）；`tests/Feature/AuthApiTest.php`（5 tests：注册登录登出、隔离与合并）；`tests/Feature/CatalogExamProfilesTest.php`（4 tests：热度 73 项、72 份 FILES 大纲/题库/展示卷合法与热度顺序）；`tests/Feature/AccountingLevelsYearsTest.php`（6 tests：会计目录项关联初/中/高三考试且 CPA 独立目录项、**初级会计按实际教材 19 章（实务 11 + 经济法 8）/ 61 KP / 161 题且每 KP 有题、2027/2026 两版次章节说明与讲义全覆盖**、4 场会计考试各 2 年×2 展示卷与 `?year=` 过滤、默认组卷 100% 最新年份题与往年优先 / `any_year`、大纲教材默认最新年份与往年切换共享知识点 ID、首页初级/中级/高级按热度相邻且热门卷 6 张）；`tests/Feature/CatalogSyllabusYearsTest.php`（3 tests：全部 75 场考试均有 2027/2026 双年份版本、无 2025 历史、2027/2026 题池均满足标准卷题型下限、每场 4 张纯年份展示卷；第一批至第八批共 73 场考试实际章节数量与章节知识点/题目覆盖；法考 15 章 / 57 知识点 / 153 题无重复题干且两年题池题型达标）；`tests/Feature/Accounting2027UpgradeTest.php`（4 tests：中级/高级/CPA 2027 版本与大纲知识点/讲义/每 KP 有题、高级会计 2027 正式大纲章节重命名与新增考点、三场考试 2026/2025/2027 题池满足 22/4/4 且 6 张展示卷纯年份、默认与指定年份动态组卷纯年份）；`tests/Feature/SubscriptionApiTest.php`（5 tests：73 项目录介绍与最近考试信息完整且会计项含 2027 官方时间、访客订阅与重复幂等、无具体考试的分类订阅、校验规则含考试不属于分类、后台订阅列表与目录介绍编辑）。全量 `php artisan test` **46 passed（86,740 assertions）**（测试在 pgsql 事务回滚下执行，不清空演示数据）。

## 前端约定（apps/web）

- **Next.js App Router + React 19 + TypeScript**，全部页面组件为客户端组件（文件顶部 `'use client'`，位于 `src/views`）。
- 路由结构（`src/app`）：
  - `/` → `app/page.tsx` → `views/Landing.tsx`：公开首页，无侧栏。顶部导航（锚点 `#exams` 开放学习 / `#directory` 考试分类 / `#papers` 热门试卷 + 「个人中心」入口 + 主题切换；`landing-nav-hide-sm` 在 ≤720px 隐藏部分锚点）、hero（标题/CTA/统计 + 「怎么学」三步卡）、**开放学习**（已上线考试：单考试用 `ExamFeatureCard` 宽幅卡，多考试用 `exam-grid`，按热度排序）、**考试分类**（国家职业资格目录浏览器，见下）、热门试卷网格（按考试热度各一张官方展示卷；开始/继续/再考一次/查看报告）。
  - `center/layout.tsx` 用 `components/Shell.tsx` 包裹（侧边栏 + 移动端顶栏/底部导航），页面：`/center`（Home 个人中心/学习台）、`/center/study`（Study 学习教材）、`/center/mock`（Mock 模拟考试）、`/center/mastery`（Mastery 掌握地图）、`/center/review`（Review 间隔复习）、`/center/mistakes`（Mistakes 错题本）、`/center/report/[attemptId]`（Report 成绩报告）。
  - `run/[attemptId]/page.tsx` 全屏做题（无侧栏）渲染 `views/Runner.tsx`。
  - `/login`、`/register` → `app/login|register/page.tsx`（`<Suspense>` 包裹，读 `?next=`）→ `views/Auth.tsx`（`mode: 'login' | 'register'`）：左侧品牌卖点（做题历史长期保存 / 针对薄弱点动态组卷 / 错题本与复习排期 / 换设备接着学），右侧表单卡片；带 `next` 参数在登录↔注册间透传；登录页不展示演示账号提示；**不做路由拦截**（游客可访问 `/center/*` 与 `/run/*`）。
  - 旧路由 `/exams`、`/papers`、`/settings` 以及 `(shell)` 路由组已移除（访问返回 404）。页面间链接统一写 `/center/...`，**不要再引用旧路径**。
- `Shell.tsx` 侧栏导航分三组：我的（`/center` 个人中心）、学习（`/center/study` 学习教材、`/center/mastery` 掌握地图、`/center/review` 间隔复习）、训练（`/center/mock` 模拟考试、`/center/mistakes` 错题本）；底部「回到首页」→ `/`；brand 与移动端 logo 也指向 `/`。**不再有「设置」「考试与考纲」「模拟组卷」入口。**
- 账号态 UI（游客不打断、登录有理由）：`store.ts` 维护 `token / user`（`zk-token` 持久化，`hydrate()` 时读回），`Providers` 顶层调用 `useAuth()`（有 token 无 user 时请求 `/auth/me`）；`api.ts` 自动附带 `Authorization: Bearer` 与 `X-Guest-Id`（`getGuestId()` 在 localStorage `zk-guest-id` 生成并缓存 UUID），遇 401 自动 `clearAuth()` 降级为游客。各视图用 `useUi((s) => s.user)` 判断是否登录：
  - 侧栏底部 `sidebar-foot` 顶部：已登录显示 `side-user`（头像首字 + 昵称 + 邮箱 + 退出 `side-user-out`），游客显示 `side-guest`（「游客模式 · 进度仅保存在本浏览器」+ 登录/注册按钮，`/login?next=当前路径`）；移动端顶栏 `mobile-user` 圆形按钮（登录→`/login`，已登录→点击展开 `mobile-user-menu` 退出登录）；退出统一走 `logout()`（`POST /auth/logout` → `clearAuth()` → `qc.clear()` → 回首页）。
  - 首页 header：游客显示「登录 / 注册」按钮（无「个人中心」按钮），已登录显示头像首字 + 「个人中心」；hero CTA 下方游客显示 `landing-guest-note` 说明。
  - 个人中心 `guest-bar`（游客模式提示 + 已有 n 份作答 + 登录/注册，→ `/login?next=/center`）；报告页底部 `guest-save`（「这份成绩只保存在当前浏览器」+ 登录并保存 / 注册新账号，`next` 指回 `/center/report/{attemptId}`，合并后仍能打开同一份报告）。
  - 登录 / 注册成功：`setAuth(token, user)` → `qc.clear()` → `router.replace(next)`；若有 `merged.attempts > 0` 用 toast 提示「已把本浏览器的 n 份作答记录合并到账号」；登录 / 注册页用 `useGuestSummary()` 显示「检测到本浏览器有 n 份作答记录…将自动合并」。
  - 模拟考试页的试卷记录：`is_owner === false` 的公开卷（如首页热门卷作答后进入记录）不显示删除按钮。
- 学习教材（`views/Study.tsx`）：基于 `GET /api/exams/{id}` 的 `chapters[].kps[]`（name/summary/importance/state）展示；左侧目录 sticky + 搜索 + 滚动高亮（IntersectionObserver）+ 每章状态点；主区顶部工具栏：按掌握度筛选 chips（全部/未学习/薄弱/巩固中/熟悉/已掌握，带计数）与「展开全部/收起全部」，筛选命中时自动展开全部命中章节并显示 `filter-note`；章节头显示平均掌握度进度条；「练这一章」→ `POST /exams/{id}/papers {kind:'chapter', source:'hybrid', chapter_ids:[ch.id]}`，「练这个知识点」→ `{kind:'chapter', source:'hybrid', kp_ids:[kp.id]}` → `POST /papers/{id}/start` → `/run/{attemptId}`。
- 模拟考试（`views/Mock.tsx`）：4 个模板卡（mock / standard / targeted / diagnostic，按 `TEMPLATE_ORDER`），按 `exam.mastery_avg` 推出推荐项（<30 诊断、<65 靶向、否则 mock），推荐卡带「推荐」徽章 + `REC_NOTE` 说明 + 主按钮，其余为 ghost；一键 `POST /exams/{id}/papers {kind, source:'hybrid'}` → start → `/run/{id}`。下方试卷记录列表（`GET /exams/{id}/papers`）包含官方公开展示卷（`meta.showcase === true` 时在 `mock-paper-top` 显示「官方」徽章 `.mock-official`，`is_owner=false` 不显示删除按钮）与自组卷，按「作答中 → 未作答 → 已提交」排序（`paperRank`），状态 pill 显示 通过/未通过 分数、作答中 x/y（带进度条）或未作答；时间用 `relTime`；删除 icon 仅在 hover / 触屏显示，确认 Modal → `DELETE /papers/{id}` 后同时 invalidate `papers`、`home`、`dashboard`。
- 个人中心（`views/Home.tsx`）：hero 标题「今天，先点亮哪一处？」（与首页 slogan 区分），有进行中试卷时显示 `hero-active` 横幅；今日计划 3 卡按 `data.today.kinds` 判断完成态（`targetedDone / reviewDone / mistakeDone`，完成后按钮变 ghost：再练一组 / 再复习一组 / 继续重做错题），标题右侧有「已完成 n/3 项 · 今日题数 · 正确率」与 `plan-steps` 三段进度；薄弱知识点每一行都是 `div.weak-item.weak-row`：主区 `Link` 去 `/center/mastery?kp=`，右侧 `weak-practice` 按钮直接 `POST {kind:'chapter', source:'hybrid', kp_ids:[id]}` 开练。
- 全屏做题（`views/Runner.tsx`）：交卷确认弹窗列出未答题号（`.confirm-jump-item`），点击关闭弹窗并 `goTo(i)`；有标记题时提示标记数量；键盘快捷键 `←/→` 切题、`A/B/C/D/1-8` 选择、`F` 标记、`Esc` 收起答题卡；`persist()` 成功后记录 `savedAt`，顶栏显示「已自动保存 HH:MM」；≤640px 隐藏试卷标题，≤430px 答题卡按钮只留图标 + 进度。
- 报告页（`views/Report.tsx`）：AI 深度诊断区域用 `useAiSettings()` 的 `aiConfigured` 决定显示「AI 一键诊断/重新生成」按钮，还是显示「AI 深度诊断暂未开启…」提示；**提示词诊断弹窗、复制提示词、粘贴 JSON 导入等已全部移除**，前台不暴露任何 AI 配置入口。逐题解析默认 `wrong`，无错题但有未答时自动显示 `unanswered`（`filterTouched` 后以用户选择为准）。
- 掌握地图（`views/Mastery.tsx`）：每张 `kp-card` 底部有「练这个知识点」按钮（`launchKp`，`{kind:'chapter', source:'hybrid', kp_ids:[kp.id]}`）；页头保留「薄弱点专项训练」。
- 所有请求通过 `api<T>(path, {method, body})`（`src/api.ts`）发往同源 `/api`，由 `next.config.ts` 的 rewrite 代理到 `http://127.0.0.1:8000`；`api()` 会自动带 `X-Guest-Id` 与已登录时的 `Authorization: Bearer`。**不要在前端硬编码 `http://127.0.0.1:8000`**，也不要绕开 `api()` 直接 `fetch`。
- 服务端状态用 TanStack Query（`hooks.ts` 或页面内 `useQuery`），变更后 `qc.invalidateQueries()`；当前考试与主题用 Zustand（`store.ts`，`hydrate()` 在 `Providers` 的 effect 中读取 localStorage，避免 SSR 水合不一致）。
- 样式全部在 `src/app/globals.css`，设计变量定义在 `:root` 与 `[data-theme='dark']`（`--accent` 朱砂、`--jade`、`--amber`、`--rose`、`--blue`、`--lv-*` 等级色、`--surface*`、`--ink*`）。**写样式只用这些变量，不要硬编码颜色**，保证浅色/深色两套主题都正常。页面级样式块：`.landing*`、`.hot-grid/.hot-paper*`、`.sidebar-home`、`.study-*`、`.mock-*`；文件末尾「2026-12-31 交互与风格优化」块包含 `.exam-feature*`（首页单考试宽幅卡）、`.plan-steps/.weak-row/.weak-practice`、`.study-toolbar/.filter-chip/.toc-dot/.study-chapter-bar`、`.mock-card.is-rec/.mock-rec-note/.mock-paper.is-active/.mock-paper-progress`、`.confirm-jump*/.runner-saved`、`.kp-card-actions` 及对应响应式规则。
- 首页考试分类浏览器（`views/Landing.tsx`）：数据来自 `data.directory`，本地过滤（73 项很小，不请求后端）。状态 `track: 'all'|'tech'|'skill'`、`type: 'all'|'admission'|'evaluation'`、`query`、`sortBy: 'catalog'|'hot'`（默认 `catalog` 按目录顺序；`hot` 按 `popularity` 升序，空值排最后）；`scoped` 计算当前大类下各类别数量用于类别胶囊（`filter-chip`，父级 `.dir-types` 覆盖其 `margin-left: auto`），`visible` 按大类 → 资格类别 → 关键词（名称/部门/子项/备注，`norm()` 去空白转小写）过滤并按 `sortBy` 排序。结构：`.dir-panel > .dir-overview`（版本说明 + 4 项统计）+ `.dir-toolbar`（`.dir-seg` 大类分段、`.dir-search` 搜索框、`.dir-types` 类别胶囊）+ `.dir-result`（常显：未筛选时说明当前排序，右侧 `dir-result-actions` 含筛选时的「清除筛选」与 `.dir-sort` 分段按钮「目录顺序 / 热门程度」）+ `.dir-body > .dir-track > .dir-type > .dir-grid > .dir-item`。条目卡片 `DirectoryCard`：`dir-item-top-left` 内 `dir-seq` + `item.is_hot` 时的 `.dir-hot`「热门」徽章（title 显示热度第 N 位）；已上线（`item.exam` 存在）加 `is-online`、显示「已上线」胶囊与掌握度环 + 考试名，点击 `enterExam(exam)` 进入 `/center`；未上线显示「筹备中」，点击打开 `DirectoryDetailModal`（实施部门 / 子项 / 备注 + 热度标签「🔥 热度榜第 N 位」+ 「题库与课程筹备中」按 `item.popularity / is_hot` 显示「报考热度排名第 N 位，属于优先上线批次…」或未上线说明，底部可「先学已上线的 …」）。筛选无结果用 `Empty` + 清除筛选。导航/hero 文案里的 73 项来自 `directory.stats`，不要写死。
- 样式块「2026-12-31 · 账号体系」在 `globals.css` 末尾：`.landing-avatar`、`.side-user*/.side-guest*`、`.mobile-user*`、`.landing-guest-note`、`.guest-bar*/.guest-save*`、`.auth-page/.auth-top*/.auth-main/.auth-intro/.auth-title(em)/.auth-lead/.auth-benefits/.auth-benefit*/.auth-card*/.auth-merge-note/.auth-form/.auth-error/.auth-submit/.auth-switch/.auth-guest/.auth-foot`（≤960px 登录页单列隐藏卖点列表，≤720px 卡片与提示条收紧、按钮整行）。
- 样式块「2026-12-31 晚 · 国家职业资格目录」在 `globals.css` 末尾：`.dir-panel/.dir-overview*/.dir-toolbar/.dir-seg*/.dir-search*/.dir-types/.dir-result/.dir-body/.dir-track*/.dir-type*/.dir-grid/.dir-item*/.dir-online/.dir-soon/.dir-ring-num/.dir-detail*/.dir-subitems`（≤720px：工具箱纵向整行、大类分段三等分、类别胶囊横向滚动、卡片单列、统计 2×2）。
- 样式块「2027-01-01 · 热门程度排序与考试分类上线」在 `globals.css` 末尾：`.dir-result-actions`（结果条右侧动作区，≤720px 整行两端对齐）、`.dir-sort` / `.dir-sort-btn(.on)`（目录顺序 / 热门程度 分段按钮）、`.dir-item-top-left`、`.dir-hot`（琥珀色「热门」徽章）。
- 样式块「2027-01-01 · 考试分类介绍、最近一场考试与邮箱订阅」在 `globals.css` 末尾：`.dir-intro*`（介绍卡片：一句话定位 + 介绍段落 + `facts` 两列要点 + 提示列表）、`.dir-exam-next*`（最近一场考试卡片：标题/倒计时 chip/报名时间/考试时间/备注/来源）、`.dir-sub-form/.dir-sub-row/.dir-sub-exam/.dir-sub-error/.dir-sub-privacy/.dir-sub-done*`（邮箱订阅表单与已订阅态，≤720px 单列）。`DirectoryDetailModal` 在原有实施部门/子项/备注之后依次渲染「考试介绍」→「最近一场考试 + 邮箱订阅」→ 已上线方向 → 相关财会资格；订阅方向在分类下有多个考试时用下拉选择（默认第一个），已订阅状态记在 localStorage `zk-exam-subs`（键 `{itemId}:{examId||0}`），支持「更换邮箱」。图标新增 `mail` / `bell`（`components/Icon.tsx`）。
- 通用 UI 组件在 `src/components/ui.tsx`（`Ring / MasteryBar / LevelBadge / KindTag / Dots / Spinner / Loading / ErrorBox / Empty / Modal / Donut / Sparkline / Stepper / Tabs / Field / PassScale`），图标在 `components/Icon.tsx`（封装开源图标库 `lucide-react`，`P` 映射把项目内的图标名映射到 Lucide 组件，新增图标从 `lucide-react` 导入并在 `P` 中登记即可；已有 `edit`、`user`、`book`、`map`、`review`、`papers`、`archive`、`notebook`、`devices` 等）。
- 文案用简体中文；成绩报告配色遵循「通过/答对 = 青玉绿、错误/未通过 = 玫瑰红」，不要反过来。
- 移动端适配断点：960px（侧边栏收起为顶栏 + 底部导航）、720px（单列；首页 720px 下 `overflow-x: clip`、CTA 纵向整行按钮，防止横向溢出）、640px（做题页顶栏隐藏试卷标题）、430px（答题卡按钮隐藏文字）。做题页答题卡在 960px 以下变为底部抽屉。
- 移动端验收提示：无头 Edge 的 `--window-size` 最小约 492px，直接截 390px 会得到被裁切的假溢出；要验证真实 390px 排版请用 CDP `Emulation.setDeviceMetricsOverride`（可参考临时脚本 `/tmp/shot.mjs` 的做法：启动 `--remote-debugging-port` 后用 Node 原生 WebSocket 调用 `Page.captureScreenshot`）。

## 修改时的注意事项

- 前端类型 `src/types.ts` 与 `Presenter.php` / 控制器返回字段保持同步；改接口时两边一起改。
- **本地提交前必须按 CI 门禁标准自检**（与 `.github/workflows/deploy.yml` 的 `backend-check` / `frontend-check` 保持一致）：后端 PHP 语法检查（`php -l`）、`composer validate --no-check-publish --strict`、`./vendor/bin/pint --test`（代码风格，自动修复用 `npm run format:api`）、后端全量 `php artisan test`；前端 `npm run lint:web`（ESLint）、`npm run format:check:web`（Prettier，自动修复用 `npm run format:web`）、`npm run typecheck:web` 与 `npm run build:web`。`npm run release` 已内置上述全部检查，任一步失败即中止，不会产生提交与 tag。
- 运行 `npm run typecheck:web` 与 `npm run build:web` 确认类型与构建通过；后端改动后 `php apps/api/artisan route:list` 与核心接口冒烟（health / home / dashboard / 组卷→作答→交卷）；后台改动后跑 `AdminPanelTest`。
- **禁止直接向 main 分支提交**：`main` 已开启 GitHub 分支保护（必须走 PR、必须通过「后端代码检查与测试」「前端类型检查与构建」检查、禁止强推与删除、管理员同样受约束），本地直接 `git push origin main` 会被拒绝。每次修改先新建功能分支 `feature-vX.Y.Z`（从最新 main 切出），在功能分支上提交并推送，再用 `gh pr create` 创建合并到 `main` 的 PR，等待检查通过后 `gh pr merge` 合并，最后拉取 `main`、打 tag `vX.Y.Z` 并推送 tag。`npm run release -- --message "<本次改动摘要>"` 已自动执行完整流程（需要本机 `gh` CLI 已登录）：门禁检查 → 新建 `feature-vX.Y.Z` → 提交并推送功能分支 → `gh pr create` → 等待 PR 检查 → `gh pr merge --merge --delete-branch` → 拉取 `main` → 打 annotated tag `vX.Y.Z` → 推送 tag。若发布中断在功能分支上，可在该 `feature-vX.Y.Z` 分支上重新执行 release（会复用已有 PR）。
- **每次完成修改且测试通过后自动发布**（用户已授权自动提交与打 tag）：运行 `npm run release -- --message "<本次改动摘要>"`。脚本 `scripts/release.mjs` 会依次执行后端语法检查、`composer validate`、`pint --test`、后端全量 `php artisan test`（自动读取 `apps/api/.env` 的 PostgreSQL 连接）、前端 ESLint、Prettier 格式检查、`typecheck:web` 与 `build:web`，任一失败立即中止且不产生提交/标签；通过后按最新 `v*` tag 递增版本（首次发布用根 `package.json` 当前版本即 `v1.0.0`，之后默认 patch，可用 `--bump minor|major` 或 `--version x.y.z`），写回 `package.json`，再按上述 `feature-vX.Y.Z` → PR → `main` 流程提交、合并、打 tag 并推送。除非用户明确要求不要提交，否则不要只留本地改动；不要用 `--skip-tests` 跳过测试。
- 不要把 API Key、数据库密码、邮箱 SMTP 授权码等真实密钥提交进仓库；`.env` 仅本地与服务器使用，`.env.example` 只保留占位符。生产环境的 `MAIL_*`、`WEB_APP_URL` 等同样只写在服务器 `/www/wwwroot/zhikao/apps/api/.env`，不要写进 `scripts/deploy-prod.sh` 或仓库文件。
- **生产部署方式**：`.github/workflows/deploy.yml` 的 `frontend-check` 在 CI 完成 `next build` 并把 `.next` 打包为 `web-next` artifact；`deploy` job 下载 artifact 后 `scp` 到 ECS `/tmp/zhikao-web-next.tar.gz`，再执行 `scripts/deploy-prod.sh`。部署脚本只执行 `npm ci --omit=dev` 并解压 `.next`，不在 2GB 的 ECS 上本地构建前端（曾因服务器本地 `npm ci` + `next build` 内存/IO 压力导致整机长时间无响应）。生产 ECS 已配置 4GB swap、真实 163 SMTP（只写服务器 `.env`）与 cron 每分钟 `php8.5 artisan schedule:run`。
- 不要在 `apps/web` 里引入 React Router；导航统一用 `next/link` 与 `next/navigation`。
- 前台定位是考生工具：不要在前台新增 AI 配置、手动组卷、考纲编辑等管理类功能，这些属于 `/admin`。
- 新增或修改任何读写 `attempts / papers / mistakes / kp_states` 的后端代码，必须先用 `Owner::scope()` / `Owner::apply()` / `Owner::ensure()` 处理归属，并补一条「他人 / 他访客看不到」的断言；前端新增需要身份的请求不要绕过 `api()`（否则不会带 token 与 guest id）。
- 游客的定位是「先体验」：不要强制登录或弹窗拦截；只在登录页 / 注册页、个人中心 `guest-bar`、报告页 `guest-save` 与侧栏账号卡这几个位置推荐登录，文案强调「做题历史长期保存、针对薄弱点组卷、换设备接着学、自动合并本浏览器记录」。
- 更细的项目计划、约定与进度见 `.agent/` 目录。
