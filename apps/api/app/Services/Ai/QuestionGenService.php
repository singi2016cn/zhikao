<?php

namespace App\Services\Ai;

use App\Models\Exam;
use App\Models\Question;

class QuestionGenService
{
    public const TYPE_ORDER = ['single', 'multiple', 'judge', 'short'];

    private const CHUNK = ['single' => 8, 'multiple' => 5, 'judge' => 8, 'short' => 3];

    public function __construct(private PromptBuilder $prompts) {}

    /**
     * 调用 AI 分批命题并入库。$spec: counts, difficulty, mode, target_kp_ids, target_notes,
     * scope_chapter_ids, scope_kp_ids, avoid_stems。
     *
     * @return Question[]
     */
    public function generate(Exam $exam, array $spec): array
    {
        $exam->loadMissing('chapters.kps');
        $created = [];
        $avoid = array_values($spec['avoid_stems'] ?? []);

        foreach (self::TYPE_ORDER as $type) {
            $need = (int) ($spec['counts'][$type] ?? 0);
            if ($need <= 0) {
                continue;
            }
            $chunk = self::CHUNK[$type] ?? 6;
            while ($need > 0) {
                $n = min($need, $chunk);
                $runSpec = $spec;
                $runSpec['avoid_stems'] = $avoid;
                $prompt = $this->prompts->paperPromptForType($exam, $runSpec, $type, $n);

                $raw = AiClient::chat([
                    ['role' => 'system', 'content' => PromptBuilder::SYSTEM],
                    ['role' => 'user', 'content' => $prompt],
                ]);
                $data = JsonUtil::decode($raw);
                $list = $data['questions'] ?? (array_is_list($data) ? $data : []);
                if (! is_array($list)) {
                    throw new AiException('ai_bad_questions', 'AI 返回的题目结构不正确，请重试或更换模型。');
                }

                $saved = 0;
                foreach ($list as $item) {
                    if ($saved >= $n) {
                        break;
                    }
                    if (! is_array($item)) {
                        continue;
                    }
                    if ($this->detectType($item['type'] ?? '') !== $type) {
                        continue;
                    }
                    $question = $this->normalizeAndSave($exam, $item, $type, $spec);
                    if ($question) {
                        $created[] = $question;
                        $avoid[] = mb_substr($question->stem, 0, 40);
                        $saved++;
                    }
                }

                if ($saved === 0) {
                    throw new AiException('ai_bad_questions', 'AI 返回的题目未通过格式校验（缺少题干、选项、答案或知识点无效），请重试或更换模型。');
                }
                $need -= $saved;
            }
        }

        return $created;
    }

    /**
     * 解析「复制提示词」模式下用户粘贴回来的 AI 文本并入库。
     *
     * @return Question[]
     */
    public function import(Exam $exam, string $text, array $spec = []): array
    {
        $exam->loadMissing('chapters.kps');
        if (trim($text) === '') {
            throw new AiException('ai_bad_questions', '请先粘贴 AI 返回的题目 JSON。');
        }
        $data = JsonUtil::decode($text);
        $list = $data['questions'] ?? (array_is_list($data) ? $data : []);
        if (! is_array($list) || count($list) === 0) {
            throw new AiException('ai_bad_questions', '没有从文本中解析到题目（需要包含 questions 数组）。');
        }

        $created = [];
        foreach ($list as $item) {
            if (! is_array($item)) {
                continue;
            }
            $type = $this->detectType($item['type'] ?? '');
            if (! $type) {
                continue;
            }
            if (! empty($spec['counts']) && is_array($spec['counts']) && array_sum($spec['counts']) > 0 && (($spec['counts'][$type] ?? 0) <= 0)) {
                continue;
            }
            $question = $this->normalizeAndSave($exam, $item, $type, $spec);
            if ($question) {
                $created[] = $question;
            }
        }

        if (empty($created)) {
            throw new AiException('ai_bad_questions', '解析到的题目未通过校验（缺少题干、选项、答案，或知识点 / 章节 ID 不属于本考试）。请确认粘贴的是完整题目 JSON。');
        }

        return $created;
    }

    public function detectType(mixed $raw): ?string
    {
        $t = strtolower(trim((string) $raw));
        $t = str_replace(['_', '-', ' '], '', $t);

        return match (true) {
            in_array($t, ['single', 'singlechoice', '单选题', '单选', '单项选择', '单项选择题'], true) => 'single',
            in_array($t, ['multiple', 'multiplechoice', 'multi', '多选题', '多选', '多项选择', '多项选择题'], true) => 'multiple',
            in_array($t, ['judge', 'truefalse', 'boolean', '判断题', '判断', '对错题'], true) => 'judge',
            in_array($t, ['short', 'essay', 'qa', 'shortanswer', '简答题', '简答', '问答', '问答题', '案例题', '案例分析'], true) => 'short',
            default => null,
        };
    }

    private function normalizeAndSave(Exam $exam, array $item, string $expectedType, array $spec): ?Question
    {
        $type = $expectedType;

        $stem = trim((string) ($item['stem'] ?? $item['question'] ?? $item['title'] ?? ''));
        if (mb_strlen($stem) < 5) {
            return null;
        }

        // ---------- 章节 ----------
        $chapters = $exam->chapters->keyBy('id');
        $chapterId = (int) ($item['chapterId'] ?? $item['chapter_id'] ?? 0);
        if (! $chapters->has($chapterId)) {
            $chapterId = 0;
        }
        // 用章节名兜底
        if ($chapterId === 0 && ! empty($item['chapterName'] ?? $item['chapter'] ?? null)) {
            $cName = trim((string) ($item['chapterName'] ?? $item['chapter']));
            $match = $chapters->first(fn ($c) => $c->name === $cName || str_contains($c->name, $cName) || str_contains($cName, $c->name));
            if ($match) {
                $chapterId = $match->id;
            }
        }

        // ---------- 知识点 ----------
        $allKps = $exam->chapters->flatMap->kps->keyBy('id');
        $rawKps = $item['kpIds'] ?? $item['kp_ids'] ?? $item['knowledgePoints'] ?? $item['kps'] ?? [];
        if (is_string($rawKps) || is_numeric($rawKps)) {
            $rawKps = [$rawKps];
        }
        $kpIds = [];
        foreach ((array) $rawKps as $v) {
            if (is_numeric($v) && $allKps->has((int) $v)) {
                $kpIds[] = (int) $v;
            } elseif (is_array($v)) {
                $vName = trim((string) ($v['name'] ?? ''));
                if ($vName !== '') {
                    $match = $allKps->first(fn ($kp) => $kp->name === $vName);
                    if ($match) {
                        $kpIds[] = $match->id;
                    }
                }
            } elseif (is_string($v)) {
                $v = trim($v);
                $match = $allKps->first(fn ($kp) => $kp->name === $v);
                if ($match) {
                    $kpIds[] = $match->id;
                }
            }
        }
        $kpIds = array_values(array_unique($kpIds));

        if ($chapterId === 0 && ! empty($kpIds)) {
            $chapterId = (int) $allKps->get($kpIds[0])->chapter_id;
        }
        if ($chapterId === 0) {
            return null; // 无法归属章节与知识点
        }

        $chapterKpIds = $exam->chapters->firstWhere('id', $chapterId)?->kps->pluck('id')->all() ?? [];
        $inChapter = array_values(array_filter($kpIds, fn ($id) => in_array($id, $chapterKpIds, true)));
        if (empty($inChapter)) {
            $inChapter = array_slice($chapterKpIds, 0, 1);
        }
        if (empty($inChapter)) {
            return null;
        }
        $kpIds = array_slice($inChapter, 0, 3);

        // ---------- 选项 ----------
        $rawOptions = $item['options'] ?? [];
        $options = [];
        if (is_array($rawOptions)) {
            foreach ($rawOptions as $k => $v) {
                $key = '';
                $text = '';
                if (is_array($v)) {
                    $key = strtoupper(trim((string) ($v['key'] ?? $v['label'] ?? $v['id'] ?? '')));
                    $text = trim((string) ($v['text'] ?? $v['content'] ?? $v['value'] ?? ''));
                    if ($key === '' && is_string($k) && ! is_numeric($k)) {
                        $key = strtoupper(trim($k));
                    }
                } elseif (is_string($v)) {
                    $text = trim($v);
                    if (is_string($k) && ! is_numeric($k) && strlen(trim($k)) <= 2) {
                        $key = strtoupper(trim($k));
                    }
                }
                if ($text === '') {
                    continue;
                }
                if (preg_match('/^([A-Fa-f])[\s\.、．:：\)）]\s*(.+)$/u', $text, $m)) {
                    if ($key === '') {
                        $key = strtoupper($m[1]);
                    }
                    $text = trim($m[2]);
                }
                if ($key !== '' && ! preg_match('/^[A-F]$/', $key)) {
                    $key = '';
                }
                $options[] = ['key' => $key, 'text' => $text];
            }
        }
        // 重建唯一且连续的选项字母
        $final = [];
        $used = [];
        foreach ($options as $opt) {
            $key = $opt['key'] !== '' && ! isset($used[$opt['key']]) ? $opt['key'] : '';
            if ($key === '') {
                for ($c = 0; $c < 8; $c++) {
                    $cand = chr(65 + $c);
                    if (! isset($used[$cand])) {
                        $key = $cand;
                        break;
                    }
                }
            }
            if ($key === '') {
                continue;
            }
            $used[$key] = true;
            $final[] = ['key' => $key, 'text' => mb_substr($opt['text'], 0, 400)];
        }
        $options = $final;

        if ($type === 'judge') {
            $options = [['key' => 'A', 'text' => '正确'], ['key' => 'B', 'text' => '错误']];
        }

        // ---------- 答案 ----------
        $rawAns = $item['answer'] ?? $item['answers'] ?? $item['correctAnswer'] ?? null;
        $answer = [];

        if ($type === 'judge') {
            $pool = is_array($rawAns) ? $rawAns : [$rawAns];
            $first = $pool[0] ?? null;
            if (is_bool($first)) {
                $answer = [$first ? 'A' : 'B'];
            } else {
                $s = strtoupper(trim((string) $first));
                if (in_array($s, ['A', '正确', '对', 'T', 'TRUE', 'Y', 'YES', '√', '是'], true)) {
                    $answer = ['A'];
                } elseif (in_array($s, ['B', '错误', '错', 'F', 'FALSE', 'N', 'NO', '×', 'X', '否'], true)) {
                    $answer = ['B'];
                }
            }
            if (count($answer) !== 1) {
                return null;
            }
        } elseif ($type === 'short') {
            $ref = trim((string) ($item['referenceAnswer'] ?? $item['reference_answer'] ?? ''));
            if ($ref === '' && is_string($rawAns)) {
                $ref = trim($rawAns);
            }
            if ($ref === '') {
                return null;
            }
            $item['referenceAnswer'] = $ref;
            $answer = [];
        } else {
            $pool = is_array($rawAns) ? $rawAns : preg_split('/[^A-Fa-f]+/', (string) $rawAns);
            $validKeys = array_column($options, 'key');
            foreach ((array) $pool as $a) {
                if (is_string($a) || is_numeric($a)) {
                    $a = strtoupper(trim((string) $a));
                    if (preg_match('/^[A-F]$/', $a) && in_array($a, $validKeys, true)) {
                        $answer[] = $a;
                    }
                }
            }
            $answer = array_values(array_unique($answer));
            if ($type === 'single') {
                if (count($options) < 2 || count($answer) !== 1) {
                    return null;
                }
            } else { // multiple
                if (count($options) < 3) {
                    return null;
                }
                if (count($answer) === 1) {
                    $type = 'single'; // 实际只有一个正确项，按单选处理
                } elseif (count($answer) < 1) {
                    return null;
                }
            }
        }

        $difficulty = (int) ($item['difficulty'] ?? 3);
        $difficulty = max(1, min(5, $difficulty));
        $explanation = trim((string) ($item['explanation'] ?? $item['analysis'] ?? ''));
        $referenceAnswer = $type === 'short' ? trim((string) ($item['referenceAnswer'] ?? '')) : null;

        $question = Question::create([
            'exam_id' => $exam->id,
            'chapter_id' => $chapterId,
            'type' => $type,
            'difficulty' => $difficulty,
            'stem' => $stem,
            'options' => $options,
            'answer' => $answer,
            'explanation' => $explanation,
            'reference_answer' => $referenceAnswer,
            'source' => 'ai',
        ]);
        $question->knowledgePoints()->sync($kpIds);

        return $question;
    }
}
