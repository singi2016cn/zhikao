# 项目体检与下一步路线图

> 盘点日期：2027-01-01（基线版本 v1.10.5）。本文件只记录「现状 → 短板 → 路线图 → 验收标准」，不写真实密钥与服务器敏感信息。

## 进展快照（2027-01-02，v1.10.7）

### 已完成

- **0.1 管理类 API 鉴权**：新增 `App\Http\Middleware\EnsureAdmin`（别名 `admin.api`）；`PUT /api/settings/ai`、`POST /api/settings/ai/test`、`POST /api/ai/outline`、`GET /api/export` 仅管理员 Bearer Token 可访问（游客 401 / 普通用户 403）；`GET /api/export` 改为分块流式输出，修复整库导出内存溢出。测试见 `AdminApiGuardTest`。
- **0.2 AI 限流与用量统计**：组卷 60/分、AI 组卷 30/分、AI 诊断与 AI 大纲 20/分；`App\Support\AiUsage` 在 `AiClient::chat` 成功/失败时按天计数到 `settings.ai_usage`（保留 30 天），后台 AI 配置页显示今日与近 30 天调用统计。
- **0.3 反馈截图治理**：`php artisan feedback:prune [--days=180]` 清理超期已处理反馈与孤儿截图，已注册每日 03:30 定时任务。
- **0.4（前端部分）ESLint + Prettier**：接入 `eslint-config-next` 16（0 error / 25 warning）与 Prettier（忽略 `globals.css`）；新增 `npm run lint:web` / `format:web` / `format:check:web`，CI 与 `release.mjs` 已纳入。
- **0.5 依赖安全**：新增 `.github/dependabot.yml`（composer / npm / github-actions 每周检查）；CI 增加 `composer audit` 与 `npm audit --omit=dev --audit-level=high`（当前为告警模式，不阻塞部署）。
- **1.1（本地部分）邮件基础设施**：本机 `apps/api/.env` 已配置 163 SMTP 并实测发信成功；`.env.example` 只保留占位符，真实授权码未进仓库。
- **1.2（核心部分）订阅邮件闭环**：迁移 `2027_01_02_000000_add_notifications_to_exam_subscriptions_table.php`（`unsubscribe_token` / `notified_events` / `last_notified_at`）；首次订阅发送确认邮件（重复提交不重发）；`GET/POST /api/subscriptions/unsubscribe` + 前台 `/unsubscribe` 退订页；`php artisan subscriptions:notify [--days=14] [--dry-run]` 每日 09:00 扫描临近开考（`schedule.exam_start` 14 天内）的订阅并发送提醒（同一节点只发一次）。测试见 `SubscriptionMailTest`。

### 进行中 / 待完成

- **0.4（后端部分）Larastan**：`larastan/larastan` 安装时 phpstan 包（约 35MB）下载多次超时，本轮暂缓；待网络条件允许后接入 `phpstan.neon` 与基线，并加入 CI 与 `release.mjs`。
- **1.1 生产环境配置**：ECS 的 `apps/api/.env` 需补充 `MAIL_*` 与 `WEB_APP_URL`（只写服务器本地，不进仓库）；服务器需配置 cron 执行 `php artisan schedule:run`（或 systemd timer），否则定时提醒不会触发；队列 worker 与失败重试仍待接入。
- **1.3 账号闭环（找回密码 / 注销已完成）**：`POST /api/auth/forgot-password`、`POST /api/auth/reset-password`、`DELETE /api/account` 与前台 `/forgot-password`、`/reset-password`、`/account` 页面已上线；重置密码后旧登录令牌全部失效，注销账号会清理个人学习记录与同邮箱订阅。**注册邮箱验证与账号数据导出入口仍待做。**
- **1.4 反馈回复闭环（已完成）**：后台反馈「标记已修复」时，若联系方式是邮箱可勾选「处理完成后邮件回复提交者」，发送 `FeedbackReplyMail` 并记录 `feedbacks.replied_at`，失败只告警不阻塞状态更新。
- **2.3 题库治理后台（已完成）**：新增 `QuestionAuditService`、`php artisan questions:audit [--exam=] [--json] [--export=csv]` 与后台「题库管理 → 题库巡检」页面（筛选考试 / 重新巡检 / 导出问题清单 CSV）。首次巡检结果：75 场考试 6188 题、1552 知识点、平均 3.99 题/知识点、2764 组重复题干涉及 5553 题（主要为非会计考试 2026 题池克隆），缺解析 / 缺知识点 / 缺年份 / 缺章节均为 0；覆盖率最低为系统集成项目管理工程师（1.92 题/知识点）。
- **2.1 去克隆（已完成四批 36 场）**：新增 `data/exams_2026/*.php` 与 `NonAccounting2026Seeder`，为 36 场非会计考试编写独立 2026 题池（前三批 27 场：教师资格、建造师、护士、执业医师、执业药师、经济师、社工、监理、造价、安全工程师、消防工程师、建筑师、房地产估价师、城乡规划师、专利代理师、导游、演出经纪、船员、执业兽医、验船师、新闻记者、播音主持、测绘师、核安全工程师、计量师、特种设备检验、勘察设计工程师；第四批 9 场：拍卖师、航空人员、母婴保健、无损检验、核设施操纵、委托公证人、税务师、资产评估师、审计师）。每场 30 题（22 单选 / 4 多选 / 4 判断），覆盖全部知识点，与 2027 跨年 0 重复，并重建 2026 年展示卷；`NonAccounting2026SeederTest` 校验跨年不重复、题型下限、知识点覆盖与幂等。全库巡检重复题干组由 2764 降至 1447、涉及题目由 5553 降至 2903（其余为未覆盖考试的克隆及跨考试同题干）。**剩余约 34 场非会计考试（含软考中级 exam #1）仍待分批去克隆**。
- **2.2 题量深度（待做）**：重点考试当前平均 2.75~4.0 题/知识点，目标 ≥ 5 题；优先补强覆盖率偏低的系统集成项目管理工程师（1.92）、初级会计（2.64）、教师资格（2.75）、经济师（3.0）。
- **阶段 2~4 其余**：运维备份回滚、可观测性、性能、SEO 等按原计划推进。

### 已知影响

- 路线图新增 `.github/dependabot.yml` 后，Dependabot 立即创建了多个依赖升级 PR（npm / composer / github-actions），会触发各自的 CI 检查；可按需合并或关闭。

## 一、现状盘点

### 产品与数据

- 前台学习闭环完整：首页（国家职业资格目录 73 项 + 开放学习 + 热门试卷）→ 个人中心（今日计划 / 薄弱点 / 走势）→ 学习教材 → 模拟考试 → 全屏做题 → 成绩报告 → 错题本 → 间隔复习 → 靶向组卷。
- 账号体系：游客（`X-Guest-Id`）可完整使用，登录 / 注册（Sanctum Bearer）自动合并游客进度；「我的学习清单」按点击记录决定工作台展示哪些考试。
- 数据规模：**75 场考试 / 713 章 / 1552 知识点 / 6188 题 / 300 张公开年份展示卷**；全部考试按实际大纲重写章节，统一 2027 / 2026 双年份版本；每场 4 张纯年份展示卷（2027/2026 × 诊断/标准）。
- 考试介绍与订阅：73 项目录均有 `intro` / `schedule`，前台可邮箱订阅报名提醒（登录后默认用账号邮箱一键订阅）；后台可维护介绍与查看订阅名单。
- 反馈：前台悬浮「建议 / Bug 反馈」，自动截屏 + 上下文入库，后台可查看、还原现场、流转状态。
- 管理后台（Filament 5）：考试 / 章节 / 知识点 / 题库（含 JSON 导入）/ 试卷与作答 / 国家职业目录 / 订阅 / 反馈 / 用户 / AI 配置 / 数据看板。

### 工程与交付

- 后端 Laravel 13 + PostgreSQL，前端 Next.js 16 + React 19 + TypeScript。
- CI/CD：`.github/workflows/deploy.yml`，push main 触发——后端语法检查、`composer validate --strict`、`pint --test`、`migrate + db:seed`、`artisan test`；前端 `typecheck` + `next build`；全部通过后 SSH 到 ECS 执行 `scripts/deploy-prod.sh` 并做健康检查。
- 本地门禁：`scripts/release.mjs` 已与 CI 对齐（语法检查 / Composer / Pint / 后端全量测试 / 前端类型检查 / 前端构建），通过后才提交、打 tag、原子推送。
- 测试：后端 48 个 Feature 测试（约 8.6 万条断言），覆盖 Owner 隔离、目录、年份版本、章节重写、后台、订阅、反馈、我的清单；无前端测试、无 E2E、无服务层单测。
- 生产：ECS（Ubuntu 26.04）+ 宝塔 + Nginx + PostgreSQL 18 + Node 22 + systemd `zhikao-web`，域名 `zhikao.illusbank.com`（API）与 `web.zhikao.illusbank.com`（Web），HTTPS 正常。

## 二、体检结论：主要短板（按风险排序）

### P0 · 安全与权限

1. **管理类 API 无鉴权**：`apps/api/routes/api.php` 中 `PUT /api/settings/ai`、`POST /api/settings/ai/test`、`POST /api/ai/outline`、`GET /api/export` 均为公开路由，未校验登录用户 `is_admin`。任何访客都能改写 AI 配置（含 base_url 指向任意外部地址）、触发 AI 调用消耗额度，或整库导出题库与答案。AGENTS 约定「AI 配置入口只在管理后台」，但 API 层仍保留了可写入口。
2. **AI 消耗类接口缺少限流**：组卷（`POST /exams/{exam}/papers`）、AI 诊断（`POST /attempts/{attempt}/ai-analysis`）、AI 大纲均未挂 `throttle`，存在被刷额度风险；也没有 AI 调用量统计与上限。
3. **账号安全能力缺失**：无邮箱验证、无找回密码、无登录失败保护（仅 60 次/分 throttle）、无账号注销与数据删除入口。
4. **反馈截图存本地 public 磁盘**：`feedbacks/YYYYm` 目录无容量限制与清理策略，长期运行会占满磁盘。

### P1 · 订阅与通知闭环

- 订阅目前**只落库不发送**：没有邮件驱动、没有队列 / 定时任务、没有发送记录与重试、没有退订入口（`exam_subscriptions.status` 已有 `active/unsubscribed` 字段但无前台操作路径）。
- 注册 / 登录没有邮件验证，订阅时无法确认邮箱真实可达。
- 后台反馈处理结果无法回传给提交者。

### P1 · 内容质量债务

- 除法考（已单独去重扩充为 153 道独立题）外，其余 74 场考试的 2026 题池由 2027 克隆而来（同题干、同知识点），全库 6188 题的实际独立题目数约为一半；跨年份组卷或切换年份时会看到重复题干。
- 平均约 4 题 / 知识点，标准卷题型下限（22 单选 / 4 多选 / 4 判断）依赖克隆题池满足；长尾技能类考试题目深度不足。
- 缺少题库治理工具：重复题干检测、缺解析 / 缺知识点 / 缺年份的巡检、按考试 / 年份的覆盖率看板。

### P1 · 运维与可观测性

- 部署脚本 `scripts/deploy-prod.sh` 直接 `git reset --hard origin/main`，**无回滚版本、无迁移前数据库备份**；未执行 `php artisan optimize`（config / route / view 缓存）；每次部署全量 `npm ci`，耗时偏长。
- 没有队列 worker 与 scheduler（`routes/console.php` 为空），无法支撑订阅提醒、AI 批处理等异步任务。
- 无错误追踪（Sentry 等）、无外部 Uptime 告警、无磁盘 / 内存监控、无日志轮转策略。
- 无 staging 环境，直接在生产验证；main 分支没有保护与 PR 预检流程。

### P1 · 工程质量

- 前端无 ESLint / Prettier，无 `lint` 脚本；后端无 PHPStan / Larastan 静态分析。
- 服务层（`MasteryService` / `PaperService` / `GradingService` / `TargetingService`）没有单元测试，只有 Feature 级覆盖；无 Playwright 等 E2E 冒烟（核心闭环：选考试 → 组卷 → 作答 → 交卷 → 报告）。
- 无依赖安全扫描（`composer audit` / `npm audit`）与 Dependabot 自动升级 PR。
- `apps/web/src/app/globals.css` 已 8100+ 行单文件，维护成本高。

### P2 · 体验与增长

- 首页为纯客户端组件，缺少 `generateMetadata`（title / description / OG 图）、`sitemap.xml`、`robots.txt`，搜索引擎收录与分享卡片弱。
- 缺少学习周报 / 月报、错题导出（PDF / Markdown / Anki）、题目收藏、学习计划（设定考试日期 → 倒计时 + 每日任务）。
- 简答题仅支持自评，未接入 AI 批改；AI 深度诊断结果未做缓存与复用。
- 后台缺少 AI 生成大纲 / 批量补题的入口（`AiController@outline` 未被后台使用）；题目搜索仅有基础筛选，无全文检索。
- 无 PWA / 离线能力；无路由级 error boundary；模态框焦点管理与可访问性可加强。

## 三、路线图

### 阶段 0 · 安全止血与工程基线（优先，1 周内）

| 编号 | 事项 | 涉及位置 | 验收标准 |
| --- | --- | --- | --- |
| 0.1 | 管理类 API 收紧：`/settings/ai` 写接口、`/settings/ai/test`、`/ai/outline`、`/export` 改为管理员专用（Sanctum + `is_admin` 中间件）或从前台路由移除，后台能力继续走 Filament | `apps/api/routes/api.php`、`SettingsController`、`AiController`、`bootstrap/app.php` | 游客 401、普通用户 403、管理员可用；补 Feature 测试 |
| 0.2 | AI 消耗类接口加限流与配额：组卷、AI 诊断、AI 大纲挂 `throttle`，记录调用次数；失败可读提示 | `routes/api.php`、`PaperController`、`AttemptController` | 超限返回 429；调用量可统计 |
| 0.3 | 反馈截图治理：限制单用户总量、后台批量清理或改存对象存储，加清理命令 | `FeedbackController`、`Feedback` 模型 | 磁盘占用可控，删除反馈同步删文件 |
| 0.4 | 前端 ESLint + Prettier 接入（`npm run lint:web`），CI 与 `release.mjs` 增加 lint；后端引入 Larastan 并设基线级别 | `apps/web/package.json`、`.github/workflows/deploy.yml`、`scripts/release.mjs`、`apps/api/phpstan.neon` | 本地与 CI 门禁均包含 lint / 静态分析且通过 |
| 0.5 | 依赖安全：开启 Dependabot（composer / npm / actions），CI 增加 `composer audit` 与 `npm audit --omit=dev`（先告警、稳定后阻塞） | `.github/dependabot.yml`、`deploy.yml` | 每周自动 PR，高危依赖可被拦截 |

### 阶段 1 · 订阅邮件与账号闭环（2~3 周）

| 编号 | 事项 | 涉及位置 | 验收标准 |
| --- | --- | --- | --- |
| 1.1 | 邮件基础设施：配置 SMTP / 第三方邮件服务（敏感配置只放服务器 `.env`），引入队列（database 或 redis 驱动）+ systemd worker，部署脚本重启 worker | `config/mail.php`、`.env.example`、`scripts/deploy-prod.sh` | 测试邮件可送达；队列进程随部署自动重启 |
| 1.2 | 订阅提醒闭环：`schedule:run` 定时扫描报名 / 考试节点（读 `directory_items.schedule`）→ 发提醒邮件；带签名退订链接的 `/unsubscribe` 页面；记录发送日志与重试；后台显示发送状态 | `SubscriptionController`、新增 Mail / Job / Command、`exam_subscriptions` 迁移 | `Mail::fake` 测试通过；退订后不再发送；后台可查看发送结果 |
| 1.3 | 账号闭环：找回密码（Laravel 密码重置）、注册邮箱验证、账号注销与个人数据导出入口 | `AuthController`、前端 `views/Auth.tsx`、`SettingsController@export` | 全流程有测试；注销后数据按策略清理 |
| 1.4 | 反馈回复闭环：后台处理反馈时可选填写回复，若提交者已登录且已验证邮箱则发送通知 | `Feedbacks` 资源、`Feedback` 模型 | 回复可送达，状态流转有记录 |

### 阶段 2 · 内容质量与题库治理（2~4 周，可分批）

| 编号 | 事项 | 涉及位置 | 验收标准 |
| --- | --- | --- | --- |
| 2.1 | 去克隆：优先热度前 10 的非会计考试，为 2026 题池补充与 2027 题干不同的独立题目（后续分批覆盖全部 74 场）；对重点考试加「跨年份题干不重复」断言 | `database/seeders/data/exams/*.php`、相关 Seeder、测试 | 重点考试 2026 题池独立且跨年 0 重复，题型下限达标 |
| 2.2 | 题量深度：平均每 KP ≥ 5 题、重点考试 ≥ 8 题，保证组卷不依赖克隆 | 同上 | 测试统计达标并固定为断言 |
| 2.3 | 题库治理后台：重复题干检测、缺解析 / 缺知识点 / 缺年份巡检、按考试与年份的覆盖率看板 | 新增 Filament Page / Widget / Command | 后台可一键巡检并导出问题清单 |
| 2.4 | 大纲更新流程：每年官方大纲发布后的校准清单与回归测试模板（沿用现有章节 / 年份测试） | `.agent/`、测试 | 新年度大纲发布可按清单完成升级 |

### 阶段 3 · 学习体验与数据洞察（3~4 周）

| 编号 | 事项 | 涉及位置 | 验收标准 |
| --- | --- | --- | --- |
| 3.1 | 学习周报 / 月报：本周题数、时长、掌握度提升、薄弱点 Top、下周计划；个人中心卡片，可选邮件推送 | `DashboardController`、`views/Home.tsx` | 数据准确、有测试；可开关邮件 |
| 3.2 | 错题导出（Markdown / PDF / Anki CSV）与打印；题目收藏 / 笔记增强 | `MistakeController`、`views/Mistakes.tsx` | 导出内容含解析与个人笔记 |
| 3.3 | 简答题 AI 批改与自评对照；AI 诊断结果缓存到 attempt，避免重复扣费 | `GradingService`、`AiAnalysisService`、`views/Report.tsx` | 未配置 AI 时优雅降级；重复点击不重复请求 |
| 3.4 | 学习计划：设定考试日期 → 倒计时 + 每日任务（复用今日计划与 SRS） | `exam_interests` 扩展或新表、`views/Home.tsx` | 计划可保存并驱动今日计划 |
| 3.5 | 可访问性与移动端：Modal 焦点管理 / ESC / aria、对比度检查；PWA manifest（离线刷题可选） | `components/ui.tsx`、`app/manifest.ts` | 键盘可完成核心操作；移动端无横向溢出 |
| 3.6 | 前端工程整理：路由级 loading / error boundary，`globals.css` 按页面拆分 | `apps/web/src/app`、`globals.css` | 构建通过且样式无回归 |

### 阶段 4 · 运维可靠性与增长（持续）

| 编号 | 事项 | 涉及位置 | 验收标准 |
| --- | --- | --- | --- |
| 4.1 | 备份与回滚：部署前 `pg_dump` 到对象存储（保留 7 / 30 天）；保留上一版本 commit 或 release 目录支持一键回滚；迁移前强制备份 | `scripts/deploy-prod.sh`、备份脚本 | 完成一次恢复演练并记录耗时 |
| 4.2 | 可观测性：Sentry（后端 + 前端）、外部 Uptime 监控（health / 首页 / 关键 API）、ECS 磁盘与内存告警、日志轮转；`/api/health` 增加 DB 检查 | `bootstrap/app.php`、`routes/api.php`、服务器配置 | 故障能在 5 分钟内收到告警 |
| 4.3 | 部署优化：执行 `php artisan optimize`；缓存 Composer 与 npm 依赖；缩短部署耗时 | `scripts/deploy-prod.sh`、`deploy.yml` | 部署耗时下降且配置缓存无报错 |
| 4.4 | 性能：`/api/home` 加缓存（短 TTL + ETag）；`PaperService::pickFromBank` 用 SQL 预筛减少全量加载；复查 `papers / attempts / questions` 索引 | `HomeController`、`PaperService`、迁移 | 首页与组卷接口 P95 响应达标 |
| 4.5 | SEO 与增长：首页关键内容服务端渲染或 `generateMetadata`（title / description / OG）、`sitemap.xml`、`robots.txt`；成绩分享海报 | `app/layout.tsx`、`app/sitemap.ts`、`views/Report.tsx` | 分享链接有正确标题与摘要图 |
| 4.6 | 流程：main 分支保护（PR + CI 必过）、可选 staging 环境、CHANGELOG 自动生成 | GitHub 设置、workflow | 直接 push main 被禁止，PR 必过检查 |

## 四、建议立即执行的 Top 5

1. **收紧管理类 API 鉴权**（P0，涉及 `/settings/ai`、`/ai/outline`、`/export`）。
2. **数据库自动备份 + 部署回滚方案**（避免迁移事故不可恢复）。
3. **订阅邮件闭环**（队列 + 定时任务 + 退订，把已收集的订阅变成真实价值）。
4. **前端 ESLint 与后端 Larastan 纳入门禁**（延续 Pint 门禁思路，防止质量回退）。
5. **热门考试 2026 题池去重去克隆**（先做前 10 场，消除跨年份重复题干）。

## 五、三个月验收指标

- **安全**：管理接口 0 匿名可写；AI 消耗接口全部限流；依赖扫描 0 高危。
- **质量**：CI 门禁包含语法 / 风格 / 静态分析 / 后端测试 / 前端 lint + 类型 + 构建；核心服务单测覆盖 ≥ 70%；关键闭环有 E2E 冒烟。
- **内容**：重点 10 场考试 2026 题池独立且跨年 0 重复；平均每 KP ≥ 5 题。
- **运维**：每日自动备份 + 至少一次恢复演练记录；部署可回滚；错误追踪与 Uptime 告警在线。
- **产品**：订阅可真实收发并可退订；学习周报上线；账号可找回密码、验证邮箱与注销。
