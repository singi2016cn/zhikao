<?php

namespace App\Services\Ai;

use App\Models\Exam;

class PromptBuilder
{
    public const SYSTEM = '你是「知考」备考系统的资深命题与教研专家，熟悉中国各类职业资格考试与学科考试的命题规范。你严谨、克制、不编造；所有输出必须是合法 JSON，不包含 Markdown 代码块或额外解释。';

    public const TYPE_LABELS = ['single' => '单选题', 'multiple' => '多选题', 'judge' => '判断题', 'short' => '简答题'];

    public static function typeRule(string $type): string
    {
        return match ($type) {
            'single' => '单选题：4 个选项（A–D），仅 1 个正确答案，answer 填写 1 个选项字母',
            'multiple' => '多选题：4–5 个选项，2–4 个正确答案，少选、错选均不得分，answer 填写全部正确选项字母',
            'judge' => '判断题：题干为一句完整陈述，options 固定为 [{"key":"A","text":"正确"},{"key":"B","text":"错误"}]，answer 为 ["A"] 或 ["B"]',
            'short' => '简答题：题干给出情境或问题，options 为空数组，answer 为空数组，referenceAnswer 给出参考答案要点（60–200 字），explanation 给出评分要点',
            default => '',
        };
    }

    public function outlinePrompt(string $name, string $category, string $notes): string
    {
        $notesText = trim($notes) !== '' ? $notes : '（未提供，请依据现行官方大纲与主流教材整理）';

        return <<<PROMPT
请为以下考试整理一份结构化考纲，用于拆解知识点、组织练习与评估掌握度。

【考试名称】{$name}
【考试类别】{$category}
【补充说明】{$notesText}

【要求】
1. 以现行官方考试大纲或主流教材为准；若没有统一大纲，则按该考试公认的知识体系拆分。
2. 章节数量 6–18 个（按教材章节或知识模块划分，名称尽量写「第1章 …」的形式）；每章提炼 3–7 个具体、可考查的核心知识点，不要写「综合能力」这类空泛表述。
3. 每个知识点给出：name（≤20字）、summary（一句话说明考什么，≤50字）、importance（1 一般 / 2 重要 / 3 高频核心）。
4. 给出该考试常见的开考时长 duration_min（分钟）与及格比例 pass_ratio（0–1 之间的小数，例如 0.6）。
5. 输出严格 JSON，不要 Markdown 代码块与解释文字，结构如下：
{"name":"考试名称","category":"考试类别","short_name":"简短别名","description":"一句话介绍","duration_min":120,"pass_ratio":0.6,"chapters":[{"name":"第1章 章节名","description":"本章概述","kps":[{"name":"知识点","summary":"一句话说明","importance":2}]}]}
PROMPT;
    }

    public function paperPromptForType(Exam $exam, array $spec, string $type, int $count): string
    {
        $scope = $this->scopeBlock($exam, $spec);
        $typeLine = self::TYPE_LABELS[$type].' '.$count.' 道 — '.self::typeRule($type);
        $difficulty = $this->difficultyLine($spec['difficulty'] ?? 'balanced');
        $avoid = $this->avoidBlock($spec['avoid_stems'] ?? []);

        return <<<PROMPT
请为以下考试原创命制题目，只输出 JSON。

【考试】{$exam->name}（{$exam->category}）
【本题型】{$typeLine}
【难度】{$difficulty}

【可选章节与知识点】（chapterId 与 kpIds 必须使用下方给出的数字 ID，不得自造）
{$scope['table']}
{$scope['target']}
{$avoid}
【命题要求】
1. 每道题只能考查上方列出的知识点；kpIds 填 1–2 个最相关的知识点 ID，chapterId 填该知识点所属章节 ID。
2. 题干严谨、情境具体、无歧义；错误选项要有迷惑性但明确错误，不得出现「以上都对 / 以上都不对 / A 和 B 均正确」这类选项。
3. explanation 说明正确答案的依据，并简要指出干扰项错在哪里（80–200 字），让做错的学生能据此学会。
4. 题目必须原创，不得照抄市面上真题原文；涉及法规、标准、数字、年份的内容以现行有效版本为准，不确定就不要出该题。
5. 各题不得重复考查同一表述；难度在 1–5 之间标注（1 送分、2 基础、3 中等、4 较难、5 拔高）。

【输出】只输出如下 JSON，不要任何解释或 Markdown 代码块：
{"questions":[{"type":"{$type}","chapterId":0,"kpIds":[0],"difficulty":3,"stem":"题干","options":[{"key":"A","text":"选项"}],"answer":["A"],"explanation":"解析","referenceAnswer":""}]}
PROMPT;
    }

    /**
     * 手动模式：一次生成整卷（全部题型在一个提示词内）。
     */
    public function paperPromptBundle(Exam $exam, array $spec): string
    {
        $scope = $this->scopeBlock($exam, $spec);
        $lines = [];
        $total = 0;
        foreach (['single', 'multiple', 'judge', 'short'] as $type) {
            $n = (int) ($spec['counts'][$type] ?? 0);
            if ($n > 0) {
                $lines[] = '- '.self::TYPE_LABELS[$type]." {$n} 道：".self::typeRule($type);
                $total += $n;
            }
        }
        $typeBlock = implode("\n", $lines);
        $difficulty = $this->difficultyLine($spec['difficulty'] ?? 'balanced');
        $avoid = $this->avoidBlock($spec['avoid_stems'] ?? []);

        return <<<PROMPT
请为以下考试原创命制一套练习卷，共 {$total} 道题，只输出 JSON。

【考试】{$exam->name}（{$exam->category}）
【题型与数量】（必须严格一致）
{$typeBlock}
【难度】{$difficulty}

【可选章节与知识点】（chapterId 与 kpIds 必须使用下方给出的数字 ID，不得自造）
{$scope['table']}
{$scope['target']}
{$avoid}
【命题要求】
1. 每道题只能考查上方列出的知识点；kpIds 填 1–2 个最相关的知识点 ID，chapterId 填该知识点所属章节 ID。
2. 题干严谨、情境具体、无歧义；错误选项要有迷惑性但明确错误，不得出现「以上都对 / 以上都不对 / A 和 B 均正确」这类选项。
3. explanation 说明正确答案的依据，并简要指出干扰项错在哪里（80–200 字）。
4. 题目必须原创，不得照抄市面上真题原文；涉及法规、标准、数字、年份的内容以现行有效版本为准，不确定就不要出该题。
5. 难度在 1–5 之间标注（1 送分、2 基础、3 中等、4 较难、5 拔高）。

【输出】只输出如下 JSON，不要任何解释或 Markdown 代码块：
{"questions":[{"type":"single","chapterId":0,"kpIds":[0],"difficulty":3,"stem":"题干","options":[{"key":"A","text":"选项 A"},{"key":"B","text":"选项 B"},{"key":"C","text":"选项 C"},{"key":"D","text":"选项 D"}],"answer":["A"],"explanation":"解析","referenceAnswer":""}]}
PROMPT;
    }

    public function analysisPrompt(array $data): string
    {
        $exam = $data['exam'];
        $wrongBlock = $data['wrong_block'] ?? '（本卷没有错题）';
        $effectBlock = $data['effect_block'] ?? '';
        $rate = round(($data['rate'] ?? 0) * 100, 1);

        return <<<PROMPT
请根据以下作答数据，为学生生成一份简洁、具体的学情诊断。

【考试】{$exam['name']}（{$exam['category']}）
【试卷】{$data['paper_title']}（{$data['kind_label']}）
【成绩】得分 {$data['score']} / {$data['total_score']}（{$rate}%），答对 {$data['correct_count']} 题，答错 {$data['wrong_count']} 题，用时 {$data['duration_text']}，及格线 {$data['pass_score']}
【知识点掌握变化】
{$effectBlock}
【错题明细】
{$wrongBlock}

【要求】
1. overall：用 2–3 句话做整体诊断（先肯定做得好的地方，再点出主要问题与失分原因），具体、不空泛，不超过 120 字。
2. errorTypes：为每道错题判断错误类型并给一句针对性点评（≤40 字）。类型只能是：concept（概念不清）、memory（记忆混淆）、careless（审题失误）、calc（计算失误）、blindspot（知识盲区）、method（方法不当）。键使用题目编号（如 "3"）。
3. advice：给出 3 条接下来 24 小时内可执行的学习建议，每条 ≤45 字，要具体到知识点或动作。
4. focus_kp_ids：从上方知识点里选出最该优先攻克的 1–4 个知识点 ID（只用数字）。
5. next_step：一句话说明下一步建议做什么（如「先回看第 3、7 题解析，再做一套靶向强化卷」）。

【输出】只输出 JSON，不要解释或 Markdown 代码块：
{"overall":"…","errorTypes":{"3":{"type":"concept","comment":"…"}},"advice":["…","…","…"],"focus_kp_ids":[0],"next_step":"…"}
PROMPT;
    }

    private function difficultyLine(string $difficulty): string
    {
        return match ($difficulty) {
            'easy' => '基础为主：约 50% 基础题（难度1–2）、40% 中等题（3）、10% 较难题（4–5）',
            'hard' => '较难为主：约 15% 基础题（1–2）、45% 中等题（3）、40% 较难题（4–5）',
            default => '均衡：约 30% 基础题（1–2）、50% 中等题（3）、20% 较难题（4–5）',
        };
    }

    private function avoidBlock(array $stems): string
    {
        if (empty($stems)) {
            return '';
        }
        $lines = array_map(fn ($s) => '· '.mb_substr((string) $s, 0, 50), array_slice($stems, 0, 10));

        return "\n【近期已做过的题目（避免雷同；可出同一知识点的变式题，但情境与设问角度需不同）】\n".implode("\n", $lines)."\n";
    }

    /**
     * 生成「章节/知识点清单 + 重点考查说明」。
     */
    private function scopeBlock(Exam $exam, array $spec): array
    {
        $exam->loadMissing('chapters.kps');
        $targetIds = array_map('intval', $spec['target_kp_ids'] ?? []);
        $scopeKpIds = array_map('intval', $spec['scope_kp_ids'] ?? []);
        $scopeChapterIds = array_map('intval', $spec['scope_chapter_ids'] ?? []);
        $notes = $spec['target_notes'] ?? [];

        // 决定要展示的章节与知识点
        $chapters = $exam->chapters;
        if (! empty($targetIds)) {
            $targetChapters = $exam->chapters->filter(fn ($c) => $c->kps->contains(fn ($k) => in_array($k->id, $targetIds, true)))->pluck('id')->all();
            $chapters = $exam->chapters->whereIn('id', $targetChapters);
            $allowedKps = null; // 该章节内全部知识点都可考
        } elseif (! empty($scopeKpIds)) {
            $chapters = $exam->chapters->filter(fn ($c) => $c->kps->contains(fn ($k) => in_array($k->id, $scopeKpIds, true)));
            $allowedKps = $scopeKpIds;
        } elseif (! empty($scopeChapterIds)) {
            $chapters = $exam->chapters->whereIn('id', $scopeChapterIds);
            $allowedKps = null;
        } else {
            $chapters = $exam->chapters;
            $allowedKps = null;
        }

        $tableLines = [];
        foreach ($chapters as $ch) {
            $kps = $ch->kps;
            if ($allowedKps !== null) {
                $kps = $kps->filter(fn ($k) => in_array($k->id, $allowedKps, true));
            }
            if ($kps->isEmpty()) {
                continue;
            }
            $parts = $kps->map(function ($kp) use ($targetIds) {
                $mark = in_array($kp->id, $targetIds, true) ? '【重点】' : '';

                return "[kp:{$kp->id}] {$kp->name}（重要度{$kp->importance}）{$mark}";
            })->implode('；');
            $tableLines[] = "- 章节 [chapterId:{$ch->id}]《{$ch->name}》：{$parts}";
        }

        $targetBlock = '';
        if (! empty($targetIds)) {
            $exam->loadMissing('chapters.kps');
            $allKps = $exam->chapters->flatMap->kps->keyBy('id');
            $lines = [];
            foreach ($targetIds as $id) {
                $kp = $allKps->get($id);
                if (! $kp) {
                    continue;
                }
                $note = $notes[$id] ?? '';
                $lines[] = "- [kp:{$id}] {$kp->name}".($note !== '' ? "（{$note}）" : '');
            }
            if (! empty($lines)) {
                $targetBlock = "\n【重点考查知识点】以下知识点掌握薄弱或近期出错，请重点覆盖（可在同一知识点上换情境、换角度出变式题）：\n".implode("\n", $lines)."\n";
            }
        }

        return ['table' => implode("\n", $tableLines), 'target' => $targetBlock];
    }
}
