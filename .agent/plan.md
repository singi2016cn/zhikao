# 项目计划 · 知考（AI 靶向备考）

## 1. 目标

一个本地运行的考试备考系统：面向职业资格考试等标准化考试，让学习者按考纲系统掌握知识点，而不是盲目刷题。

核心闭环（每一步都已在当前版本实现）：

```
① 考纲        AI 按最新公开大纲生成章节与知识点；或手动/粘贴 JSON 导入
② 组卷        题库优先 / 题库+AI 补题 / AI 全新出题；7 种卷型 + 模板
③ 作答        全屏做题页：计时、答题卡、标记、自动保存、简答自评
④ 判分与更新   自动判分 → 掌握度（贝叶斯加权）→ SM-2 间隔重复 → 错题本
⑤ 诊断        本地规则诊断（章节得分/错误类型/薄弱点/建议）+ AI 深度诊断
⑥ 再训练      靶向卷（薄弱 × 重要度 + 到期 + 错题）→ 回到 ③
⑦ 间隔复习    到期知识点小卷复习；错题连续答对 2 次自动移出
```

## 2. 技术架构

| 层 | 选型 | 说明 |
| --- | --- | --- |
| 后端 | Laravel 13 · PHP 8.6 | 纯 JSON API，位于 `apps/api`，业务全部在 `app/Services` |
| 数据库 | PostgreSQL 19（FlyEnv，127.0.0.1:5432，库/用户/密码均为 `zhikao`） | 9 张业务表，单迁移文件 |
| 前端 | Next.js 16 App Router · React 19 · TypeScript | 位于 `apps/web`，`/api/*` rewrite 到 Laravel |
| 前端状态 | TanStack Query（服务端状态）+ Zustand（当前考试/主题/toast） | `hooks.ts` / `store.ts` |
| AI | OpenAI 兼容协议，预设 DeepSeek/通义/OpenAI/硅基/智谱/自定义 | 三种使用模式：direct / prompt / import |
| 样式 | 原生 CSS 变量 + 手写组件（无 UI 库） | `src/app/globals.css`，新中式「宣纸 · 朱砂 · 墨色」 |

## 3. 关键设计决策

1. **没有 API Key 也能走通全流程**：所有 AI 能力都提供 `direct / prompt / import` 三模式；不配置模型时也可用内置题库组卷、用「复制提示词」让用户去任意 AI 对话完成命题/诊断。
2. **掌握度 = 贝叶斯加权**：先验 `1.6 × 24%`，每次作答按难度与对错更新，30 天半衰期衰减；配合 SM-2 间隔表 `[1,3,7,15,30,60]` 天。
3. **靶向排序可解释**：`TargetingService::priorities` 输出每项的优先级与 `reason` 文案，直接展示在首页/复习页/提示词里。
4. **错题本即掌握度闭环的一部分**：错题按题维护 `resolve_streak`，连续答对 2 次 → `mastered`；同一题再次答错 → 重新 `open` 并累计 `wrong_count`。
5. **AI 生成内容先校验再入库**：`QuestionGenService::normalizeAndSave` / `OutlineService::normalize` 会按名称匹配章节知识点、补齐/降级题型、校验答案，解析失败抛出可读中文错误。
6. **前端的「卷」是资产**：组卷即持久化试卷 `papers`，同一份卷可重复作答（每次一个 `attempt`），历史试卷在组卷页右侧列表可继续/看报告/删除。
7. **SSR 安全**：Zustand 初始状态不读 `localStorage`，由 `Providers` 的 effect 调 `hydrate()`；主题图标用 CSS 切换，避免水合不一致。

## 4. 数据模型（简）

- `exams` 考试（名称、类别、日期、时长、及格比例、来源）
- `chapters` 章节 → `knowledge_points` 知识点（名称、摘要、重要度 1–3）
- `questions` 题目（single/multiple/judge/short，options JSON，answer JSON，explanation，reference_answer，chapter_id）+ `question_knowledge_point` 多对多
- `papers` 试卷（kind、question_ids JSON、duration_min、totals、meta JSON、status）
- `attempts` 作答（answers/progress JSON、score、correct/wrong、duration_sec、analysis JSON、kp_effects JSON、ai_analysis JSON）
- `mistakes` 错题（exam_id+question_id 唯一，wrong_count、resolve_streak、status open/mastered、error_type、note、history JSON）
- `kp_states` 知识点状态（exam_id+kp_id 唯一，mastery、level、attempts、correct、correct_streak、srs JSON、recent JSON）
- `settings` 键值（目前仅 `ai` 配置）

## 5. 里程碑

- [x] M1 后端骨架：迁移、模型、服务、控制器、路由、种子
- [x] M2 后端闭环验证（API 冒烟：组卷→作答→交卷→报告→错题→复习→再组卷）
- [x] M3 前端（Vite 方案起稿，后切换 Next.js）：设计系统、全部页面
- [x] M4 从 Vite 迁移到 Next.js App Router（当前）
- [x] M5 Monorepo 收尾：根脚本一键启动、AGENTS.md、.agent、README
- [ ] M6 后续可选：错题导出、题目编辑、全文检索、AI 批量补题、PWA 离线等
