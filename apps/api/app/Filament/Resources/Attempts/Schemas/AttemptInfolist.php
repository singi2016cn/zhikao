<?php

namespace App\Filament\Resources\Attempts\Schemas;

use App\Filament\Resources\Papers\PaperResource;
use App\Filament\Support\Options;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AttemptInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('作答概况')
                    ->schema([
                        TextEntry::make('id')->label('作答 ID'),
                        TextEntry::make('exam.name')->label('考试'),
                        TextEntry::make('paper.title')
                            ->label('试卷')
                            ->url(fn (Attempt $record) => $record->paper_id
                                ? PaperResource::getUrl('view', ['record' => $record->paper_id])
                                : null),
                        TextEntry::make('learner')
                            ->label('作答者')
                            ->badge()
                            ->state(fn (Attempt $record) => $record->user_id
                                ? ((User::whereKey($record->user_id)->value('name') ?? '用户 #'.$record->user_id).' · '.User::whereKey($record->user_id)->value('email'))
                                : ($record->guest_id ? '游客（本浏览器匿名）' : '公共'))
                            ->color(fn (Attempt $record) => $record->user_id ? 'success' : 'gray'),
                        TextEntry::make('status')
                            ->label('状态')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Options::label(Options::ATTEMPT_STATUSES, $state))
                            ->color(fn ($state) => $state === 'submitted' ? 'success' : 'warning'),
                        TextEntry::make('score')
                            ->label('得分 / 满分')
                            ->formatStateUsing(fn ($state, Attempt $record) => rtrim(rtrim(number_format((float) $state, 1, '.', ''), '0'), '.').' / '.rtrim(rtrim(number_format((float) $record->total_score, 1, '.', ''), '0'), '.')),
                        TextEntry::make('rate')
                            ->label('得分率')
                            ->state(fn (Attempt $record) => $record->total_score > 0 ? round($record->score / $record->total_score * 100).'%' : '—'),
                        TextEntry::make('correct_count')->label('答对题数'),
                        TextEntry::make('wrong_count')->label('答错题数'),
                        TextEntry::make('duration')
                            ->label('用时')
                            ->state(fn (Attempt $record) => self::fmtDuration($record->duration_sec)),
                        TextEntry::make('started_at')->label('开始时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                        TextEntry::make('submitted_at')->label('交卷时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
                Section::make('逐题作答明细')
                    ->schema([
                        TextEntry::make('answers_detail')
                            ->label('答题详情')
                            ->html()
                            ->state(fn (Attempt $record) => self::renderAnswers($record))
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                Section::make('学习反馈')
                    ->schema([
                        TextEntry::make('analysis_headline')
                            ->label('结论')
                            ->state(fn (Attempt $record) => $record->analysis['headline'] ?? '—')
                            ->columnSpanFull(),
                        TextEntry::make('weak_points')
                            ->label('暴露的薄弱点')
                            ->state(fn (Attempt $record) => collect($record->analysis['weak_points'] ?? [])->map(fn ($w) => is_array($w) ? ($w['kp_name'] ?? $w['name'] ?? json_encode($w, JSON_UNESCAPED_UNICODE)) : $w)->implode('、') ?: '—')
                            ->columnSpanFull(),
                        TextEntry::make('suggestions')
                            ->label('下一步建议')
                            ->state(fn (Attempt $record) => collect($record->analysis['suggestions'] ?? [])->map(fn ($s) => is_array($s) ? ($s['text'] ?? $s['title'] ?? json_encode($s, JSON_UNESCAPED_UNICODE)) : $s)->implode("\n") ?: '—')
                            ->columnSpanFull(),
                        TextEntry::make('ai_analysis')
                            ->label('AI 诊断')
                            ->state(fn (Attempt $record) => $record->ai_analysis ? json_encode($record->ai_analysis, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '未生成')
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull(),
            ]);
    }

    private static function fmtDuration(?int $seconds): string
    {
        $seconds = (int) $seconds;
        if ($seconds <= 0) {
            return '—';
        }
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;

        return $m > 0 ? "{$m} 分 {$s} 秒" : "{$s} 秒";
    }

    private static function renderAnswers(Attempt $record): string
    {
        $paper = $record->paper;
        $ids = $paper?->question_ids ?? [];
        if ($ids === []) {
            return '—';
        }

        $questions = Question::query()->whereIn('id', $ids)->get()->keyBy('id');
        $stored = $record->answers ?? [];
        $rows = '';

        foreach ($ids as $i => $qid) {
            $q = $questions->get($qid);
            $entry = $stored[$qid] ?? $stored[(string) $qid] ?? null;
            $userAnswer = is_array($entry) && array_key_exists('answer', $entry) ? (array) ($entry['answer'] ?? []) : (is_array($entry) ? $entry : []);
            $isCorrect = is_array($entry) ? ($entry['is_correct'] ?? null) : null;
            $answered = is_array($entry) && array_key_exists('answered', $entry) ? (bool) $entry['answered'] : $userAnswer !== [];
            $timeSec = is_array($entry) ? ($entry['time_sec'] ?? null) : null;
            $errorType = is_array($entry) ? ($entry['error_type'] ?? null) : null;

            if (! $answered) {
                $status = '<span style="color:#8a8375">未作答</span>';
            } elseif ($isCorrect === true) {
                $status = '<span style="color:#16a34a;font-weight:600">✓ 正确</span>';
            } elseif ($isCorrect === false) {
                $status = '<span style="color:#dc2626;font-weight:600">✗ 错误</span>';
            } else {
                $status = '—';
            }

            if ($record->status !== 'submitted') {
                $status = '<span style="color:#b17a16">未交卷</span>';
            }

            $type = $q ? Options::label(Options::TYPES, $q->type) : '—';
            $stem = $q ? e(mb_strimwidth($q->stem, 0, 60, '…')) : '题目 #'.e((string) $qid).' 已不存在';
            $mine = $q && $q->type === 'short'
                ? nl2br(e(mb_strimwidth(implode(' ', $userAnswer), 0, 80, '…')))
                : (e(implode('', array_map('strval', $userAnswer))) ?: '—');
            $correct = '—';
            if ($q) {
                if ($q->type === 'short') {
                    $correct = '见解析';
                } else {
                    $correctText = implode('', array_map('strval', $q->answer ?? []));
                    $correct = $correctText !== '' ? e($correctText) : '—';
                }
            }
            $errorLabel = $errorType ? Options::label(Options::ERROR_TYPES, $errorType) : '';

            $divider = 'border-bottom:1px solid rgba(128,128,128,.22)';
            $rows .= '<tr>'
                .'<td style="padding:6px 8px;'.$divider.';white-space:nowrap">'.($i + 1).'</td>'
                .'<td style="padding:6px 8px;'.$divider.';white-space:nowrap">'.$type.'</td>'
                .'<td style="padding:6px 8px;'.$divider.'">'.$stem.'</td>'
                .'<td style="padding:6px 8px;'.$divider.';max-width:180px">'.$mine.'</td>'
                .'<td style="padding:6px 8px;'.$divider.';white-space:nowrap">'.$correct.'</td>'
                .'<td style="padding:6px 8px;'.$divider.';white-space:nowrap">'.$status.($errorLabel ? ' <span style="opacity:.75">('.$errorLabel.')</span>' : '').'</td>'
                .'<td style="padding:6px 8px;'.$divider.';white-space:nowrap;text-align:right">'.($timeSec !== null ? e((string) $timeSec).'s' : '—').'</td>'
                .'</tr>';
        }

        $th = 'text-align:left;padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.4);white-space:nowrap';

        return '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'
            .'<thead><tr>'
            .'<th style="'.$th.'">#</th><th style="'.$th.'">题型</th><th style="'.$th.'">题干</th>'
            .'<th style="'.$th.'">你的答案</th><th style="'.$th.'">正确答案</th><th style="'.$th.'">结果</th><th style="'.$th.';text-align:right">用时</th>'
            .'</tr></thead><tbody>'.$rows.'</tbody></table></div>';
    }
}
