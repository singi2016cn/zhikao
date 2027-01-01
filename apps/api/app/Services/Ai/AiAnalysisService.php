<?php

namespace App\Services\Ai;

use App\Models\Attempt;
use App\Models\Mistake;
use App\Models\Question;
use App\Services\Learning\LocalAnalyzer;
use App\Services\Learning\PaperService;
use App\Support\Owner;

class AiAnalysisService
{
    public function __construct(private PromptBuilder $prompts) {}

    public function prompt(Attempt $attempt): string
    {
        $attempt->loadMissing(['paper', 'exam']);
        $paper = $attempt->paper;
        $exam = $attempt->exam;
        $questions = Question::whereIn('id', $paper->question_ids ?? [])->with('knowledgePoints')->get()->keyBy('id');
        $answers = $attempt->answers ?? [];

        $wrongLines = [];
        $n = 0;
        foreach ($paper->question_ids ?? [] as $idx => $qid) {
            $q = $questions->get((int) $qid);
            if (! $q) {
                continue;
            }
            $res = $answers[$qid] ?? $answers[(string) $qid] ?? [];
            if ($res['is_correct'] ?? false) {
                continue;
            }
            $n++;
            $ua = $res['answer'] ?? [];
            $uaText = count($ua) ? implode('', $ua) : '未作答';
            $ansText = implode('', $q->answer ?? []) ?: '见参考要点';
            $kpNames = $q->knowledgePoints->pluck('name')->implode('、');
            $time = isset($res['time_sec']) && $res['time_sec'] !== null ? round((float) $res['time_sec']).' 秒' : '—';
            $err = $res['error_type'] ?? 'concept';
            $wrongLines[] = '第'.($idx + 1).'题（编号 '.$q->id.'）［'.(PaperService::TYPE_LABELS[$q->type] ?? $q->type).'］'.mb_substr($q->stem, 0, 110)
                ." ｜ 你的答案：{$uaText} ｜ 正确答案：{$ansText} ｜ 知识点：{$kpNames} ｜ 用时：{$time} ｜ 初判：".(LocalAnalyzer::ERROR_TYPES[$err] ?? $err);
        }

        $kpLines = [];
        foreach (($attempt->kp_effects ?? []) as $e) {
            $kpLines[] = "- {$e['name']}：{$e['before']}% → {$e['after']}%（".self::levelLabel($e['level'] ?? '').'）';
        }

        $data = [
            'exam' => ['name' => $exam->name, 'category' => $exam->category],
            'paper_title' => $paper->title,
            'kind_label' => PaperService::KIND_LABELS[$paper->kind] ?? $paper->kind,
            'score' => $attempt->score,
            'total_score' => $attempt->total_score,
            'correct_count' => $attempt->correct_count,
            'wrong_count' => $attempt->wrong_count,
            'duration_text' => self::durationText((int) $attempt->duration_sec),
            'pass_score' => $paper->pass_score,
            'rate' => $attempt->total_score > 0 ? $attempt->score / $attempt->total_score : 0,
            'effect_block' => empty($kpLines) ? '（暂无）' : implode("\n", $kpLines),
            'wrong_block' => empty($wrongLines) ? '（本卷全对，无错题；请给出保持与拔高的建议）' : implode("\n", $wrongLines),
        ];

        return $this->prompts->analysisPrompt($data);
    }

    public function generate(Attempt $attempt): array
    {
        $this->ensureSubmitted($attempt);
        $raw = AiClient::chat([
            ['role' => 'system', 'content' => PromptBuilder::SYSTEM],
            ['role' => 'user', 'content' => $this->prompt($attempt)],
        ]);

        return $this->persist($attempt, $raw);
    }

    public function import(Attempt $attempt, string $text): array
    {
        $this->ensureSubmitted($attempt);

        return $this->persist($attempt, $text);
    }

    private function ensureSubmitted(Attempt $attempt): void
    {
        if ($attempt->status !== 'submitted') {
            throw new AiException('attempt_not_submitted', '交卷后才能生成学情诊断。');
        }
    }

    public function persist(Attempt $attempt, string $text): array
    {
        $data = JsonUtil::decode($text);
        $analysis = $this->normalize($attempt, $data);
        $attempt->ai_analysis = $analysis;
        $attempt->save();

        // AI 判定的错误类型回填错题本
        foreach (($analysis['error_types'] ?? []) as $qid => $et) {
            $mistake = Owner::scope(Mistake::where('exam_id', $attempt->exam_id)->where('question_id', (int) $qid))->first();
            if ($mistake && ! empty($et['type'])) {
                $mistake->error_type = $et['type'];
                $mistake->save();
            }
        }

        return $analysis;
    }

    private function normalize(Attempt $attempt, array $data): array
    {
        $paper = $attempt->paper;
        $questions = Question::whereIn('id', $paper->question_ids ?? [])->get()->keyBy('id');
        $indexToId = [];
        foreach (($paper->question_ids ?? []) as $i => $qid) {
            $indexToId[(string) ($i + 1)] = (int) $qid;
        }

        $errorTypes = [];
        $rawErrors = $data['errorTypes'] ?? $data['error_types'] ?? [];
        if (is_array($rawErrors)) {
            foreach ($rawErrors as $key => $val) {
                $type = is_array($val) ? (string) ($val['type'] ?? '') : (string) $val;
                $comment = is_array($val) ? (string) ($val['comment'] ?? '') : '';
                if (! isset(LocalAnalyzer::ERROR_TYPES[$type])) {
                    $type = 'concept';
                }
                $qid = $indexToId[(string) $key] ?? (is_numeric($key) && $questions->has((int) $key) ? (int) $key : null);
                if (! $qid) {
                    continue;
                }
                $errorTypes[(string) $qid] = [
                    'type' => $type,
                    'label' => LocalAnalyzer::ERROR_TYPES[$type],
                    'comment' => mb_substr(trim($comment), 0, 120),
                ];
            }
        }

        $advice = array_values(array_filter(array_map(
            fn ($a) => mb_substr(trim((string) $a), 0, 120),
            (array) ($data['advice'] ?? [])
        )));
        $focus = array_values(array_filter(array_map('intval', (array) ($data['focus_kp_ids'] ?? $data['focusKpIds'] ?? [])), fn ($id) => $id > 0));
        $overall = trim((string) ($data['overall'] ?? ''));

        if ($overall === '' && empty($errorTypes) && empty($advice)) {
            throw new AiException('ai_bad_analysis', 'AI 返回的诊断内容无法解析，请重试或更换模型。');
        }

        return [
            'overall' => $overall,
            'error_types' => $errorTypes,
            'advice' => $advice,
            'focus_kp_ids' => $focus,
            'next_step' => trim((string) ($data['next_step'] ?? $data['nextStep'] ?? '')),
            'model' => (string) (AiClient::config()['model'] ?? ''),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public static function levelLabel(string $level): string
    {
        return match ($level) {
            'mastered' => '已掌握',
            'familiar' => '熟悉',
            'learning' => '巩固中',
            'weak' => '薄弱',
            default => '未学习',
        };
    }

    public static function durationText(int $seconds): string
    {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        return $m > 0 ? "{$m} 分 {$s} 秒" : "{$s} 秒";
    }
}
