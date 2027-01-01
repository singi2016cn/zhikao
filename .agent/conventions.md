# 项目约定

> 与根目录 `AGENTS.md` 配套，这里记更细的「怎么改」规则。

## 后端（apps/api）

1. **新增接口**：路由加在 `routes/api.php`（统一 `/api` 前缀）；控制器放 `app/Http/Controllers/Api/`；响应字段尽量通过 `App\Support\Presenter` 组装。
2. **异常**：业务失败抛 `DomainException('中文提示')`；AI 相关抛 `AiException(错误码, 中文提示)`，已统一映射 422 `{message, code}`。
3. **校验**：一律用 `$request->validate([...])`，中文字段提示可按需补充。
4. **AI 能力三模式**：后端接口仍保留 `mode/action` 为 `direct | prompt | import`（`AiController` 等，兼容旧调用）；但**前台只使用 `direct` + `source:'hybrid'`**，提示词模式与粘贴导入仅属于后台/兼容层，不要再在 `views/*` 里露出。`PromptBuilder::SYSTEM` 为统一 system 提示，`import` 接收 `text`。AI 配置只在 `/admin/ai-settings` 维护，`GET /api/settings/ai` 只返回 `configured` 等非敏感字段。
5. **提示词**：统一在 `PromptBuilder` 中拼装，包含题型/数量/范围/知识点权重/避免重复题干等；JSON 输出要求写在提示词末尾，解析交给 `JsonUtil::decode` 容错。
6. **计分与规则常量**：题型顺序 `PaperService::TYPE_ORDER`，分值 `PaperService::SCORE_RULE`，卷型标签 `KIND_LABELS`，错误类型 `LocalAnalyzer::ERROR_TYPES`。改分值只改这一处。
7. **迁移**：不要在旧迁移上改字段，新增迁移文件并重跑 `php artisan migrate`；演示数据用 `php artisan migrate:fresh --seed`。
8. **演示数据**：`DemoExamSeeder` 依赖题库里题目引用的章节名/知识点名匹配（`QuestionGenService` 同步逻辑）；改种子里的知识点名称时注意与 `QUESTIONS` 中的 kp 名保持一致，否则题会挂不到知识点上（交卷后 kp 无更新）。
9. **Seed 幂等**：DemoExamSeeder 发现同名考试已存在会跳过；DemoActivitySeeder 发现已有 attempt 会跳过。
10. **数据归属**：`attempts / papers / mistakes / kp_states` 一律经 `App\Support\Owner` 读写——查询 `Owner::scope($query)`（包括 `with(['attempts' => fn ($q) => Owner::scope($q)])` 闭包）、创建 `Owner::create` 式写法（`Owner::apply($model)` 后记得 `save()` 或 merge `Owner::context()->attributes()`）、单条资源 `Owner::ensure($model)`。新增接口默认对「登录用户 / 浏览器游客（`X-Guest-Id`）/ 公共桶」三种上下文都成立；Seeder、命令、测试里需要模拟登录用 `app(OwnerContext::class)->actingAs($user)`，测完 `reset()`。
11. **账号接口**：`AuthController` 的 register / login 都接受可选 `guest_id`，成功时调用 `GuestMergeService::merge()` 并返回 `merged` 统计；密码用 `Hash`（模型 casts `hashed`），token 为 Sanctum `createToken('web')`，前端以 `Authorization: Bearer` 携带。公开模板（`GET /api/papers/{id}`、`POST /api/papers/{id}/start`）不做归属校验，其余作答数据一律校验。
12. **热度排名与按热度上线**：`DirectorySeeder::POPULARITY` 是目录报考热度的唯一来源（顺序即 1..73，`"track:seq"`，覆盖全部 73 项）；`directory_items.popularity` 可空（null 排最后），`Directory::HOT_LIMIT = 10` 决定前台「热门」标记，后台可单独改热度。上线一批考试只追加 `database/seeders/data/exams/NN_xxx.php` 并插入 `CatalogExamSeeder::FILES`（顺序必须与热度一致，`CatalogExamProfilesTest` 会校验）；数据文件返回 `directory / exam / syllabus / questions / hot_papers`，题目按 `[章节下标, [知识点名], 题型, 难度, 题干, 选项|null, 答案, 解析]` 编写，seed 时严格校验且每个知识点至少要有 1 道题覆盖（`CatalogExamProfilesTest` 校验 6 章、≥15 知识点、≥30 题、每章/每知识点有题、每题有解析）。官方展示卷创建前必须 `OwnerContext::reset()`（落公共桶 `user_id/guest_id` 均空）并设 `meta.showcase = true`；`Presenter::paperSummary` 对展示卷返回 `is_owner=false`，`PaperController::destroy` 对展示卷返回 403，`GET /api/exams/{exam}/papers` 对匿名访客也返回官方展示卷。

## 前端（apps/web）

1. **路由**：`src/app/**/page.tsx` 只做薄壳（`import X from '@/views/X'; export default () => <X />`），实现放 `src/views`。公开首页是 `src/app/page.tsx`（无侧栏，渲染 `views/Landing.tsx`）；新增带侧边栏的页面放 `src/app/center/` 下（路由 `/center/...`），并在 `components/Shell.tsx` 的 `NAV` / `MOBILE_NAV` 注册。旧路由 `/exams`、`/papers`、`/settings` 与 `(shell)` 路由组已移除，**不要新增或引用旧路径**。前台不要加 AI 配置、考纲/考试管理、手动组卷等管理功能（这些在 `/admin`）。
2. **客户端组件**：`views/*` 与 `components/*` 首行 `'use client'`；`src/app/**/page.tsx` 与 `layout.tsx` 保持服务端组件。
3. **导航**：`next/link` 的 `href`；编程式跳转 `useRouter()`（`next/navigation`）；读参数 `useParams()` / `useSearchParams()`（后者必须包 `<Suspense>`，已在 Mastery、Auth 等页面处理）。所有个人中心内链接写 `/center/...`，首页写 `/`。推荐登录的链接带上 `?next=当前路径`（如 `/login?next=/center/report/12`），Auth 页会原样跳回。
3.1 **登录态**：用 `useUi((s) => s.user)` 判断是否已登录（`Providers` 已调用 `useAuth()` 恢复登录态）；登录 / 注册成功后 `setAuth(token, user)`、`qc.clear()`、`router.replace(next)`；退出走 `POST /auth/logout` + `clearAuth()` + `qc.clear()`。不要在页面里手写 fetch 或读 localStorage token，统一走 `api()` / `hooks.ts`。
4. **数据请求**：只通过 `api()`（同源 `/api`）或 `hooks.ts` 中的封装；变更成功后 `qc.invalidateQueries()`，避免手写缓存。
5. **AI 模块的加载态**：`setBusy('key')` 粒度到按钮，文案要说明正在做什么（如「AI 正在整理考纲…」「正在命题组卷…」）。
6. **样式规范**：
   - 只用 `globals.css` 里的 CSS 变量与已有组件类，新类名加在对应分区末尾（`/* ---------- 页面名 ---------- */`）。
   - 圆角：卡片 18px、输入/按钮 10–12px、pill 99px；阴影 `--shadow`；标题用 `--serif`，数字用 `.num`（DIN 类字体 + tabular-nums）。
   - 颜色语义：朱砂 `--accent` = 主行动/当前项；青玉 `--jade` = 通过/正确/已掌握；琥珀 `--amber` = 到期/标记/提示；玫瑰 `--rose` = 错误/未通过/危险；黛蓝 `--blue` = 信息/多选。
   - 深色模式通过 `[data-theme='dark']` 覆盖变量实现，不在组件里写死颜色。
7. **文案**：简体中文，克制、具体；按钮写清动作（「生成试卷并开始作答」而不是「提交」）；错误提示可操作（说清怎么解决）。
8. **类型**：接口响应类型全部放 `src/types.ts`；`api<T>()` 显式传泛型。改后端字段时同步改这里。
9. **图标**：`components/Icon.tsx` 的 `P` 对象里新增，统一 `viewBox 0 0 24 24`，stroke 风格。
10. **自检**：提交前跑 `npm run typecheck:web`；涉及构建配置/新依赖时再跑 `npm run build:web`。

## 环境与安全

- 本地 PostgreSQL（FlyEnv）：`127.0.0.1:5432`，数据库 `zhikao`，角色 `zhikao/zhikao`（trust 认证，仅本机使用）。
- Laravel `.env` 与 `apps/web/.env.local` 不入库；`apps/api/.env.example`、`apps/web/.env.example` 保持同步（Key 留空）。
- 前端不能直连 `http://127.0.0.1:8000`，必须走同源 `/api`（`next.config.ts` 的 `API_ORIGIN` 可覆盖）。
- 导出接口 `/api/export` 已剔除 `api_key`，前端下载为 JSON 备份。
