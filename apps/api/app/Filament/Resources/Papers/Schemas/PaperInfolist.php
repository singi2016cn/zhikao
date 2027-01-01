<?php

namespace App\Filament\Resources\Papers\Schemas;

use App\Filament\Support\Options;
use App\Models\Paper;
use App\Models\Question;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaperInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('试卷信息')
                    ->schema([
                        TextEntry::make('title')->label('试卷名称'),
                        TextEntry::make('exam.name')->label('所属考试'),
                        TextEntry::make('kind')
                            ->label('卷型')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Options::label(Options::kinds(), $state))
                            ->color('gray'),
                        TextEntry::make('status')
                            ->label('状态')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Options::label(Options::PAPER_STATUSES, $state))
                            ->color(fn ($state) => match ($state) {
                                'done' => 'success',
                                'in_progress' => 'warning',
                                default => 'gray',
                            }),
                        TextEntry::make('question_count')
                            ->label('题数')
                            ->state(fn ($record) => count($record->question_ids ?? [])),
                        TextEntry::make('total_score')->label('满分'),
                        TextEntry::make('pass_score')->label('及格分'),
                        TextEntry::make('duration_min')->label('时长（分钟）'),
                        TextEntry::make('created_at')->label('生成时间')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
                Section::make('题目构成')
                    ->schema([
                        TextEntry::make('questions_overview')
                            ->label('题目列表')
                            ->html()
                            ->state(fn (Paper $record) => self::renderQuestions($record))
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                Section::make('组卷参数')
                    ->schema([
                        TextEntry::make('score_rule')
                            ->label('计分规则')
                            ->state(fn (Paper $record) => json_encode($record->score_rule ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
                            ->columnSpanFull(),
                        TextEntry::make('meta')
                            ->label('组卷元数据')
                            ->state(fn (Paper $record) => json_encode($record->meta ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    ->columnSpanFull(),
            ]);
    }

    private static function renderQuestions(Paper $paper): string
    {
        $ids = $paper->question_ids ?? [];
        if ($ids === []) {
            return '—';
        }

        $questions = Question::query()->whereIn('id', $ids)->get()->keyBy('id');
        $rows = '';
        foreach ($ids as $i => $qid) {
            $q = $questions->get($qid);
            if (! $q) {
                $rows .= '<tr><td style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25)">'.($i + 1).'</td><td colspan="3" style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25)">题目 #'.e((string) $qid).' 已不存在</td></tr>';

                continue;
            }
            $stem = e(mb_strimwidth($q->stem, 0, 70, '…'));
            $type = e(Options::label(Options::TYPES, $q->type));
            $rows .= '<tr>'
                .'<td style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);white-space:nowrap">'.($i + 1).'</td>'
                .'<td style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);white-space:nowrap">'.$type.'</td>'
                .'<td style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25)">'.$stem.'</td>'
                .'<td style="padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);white-space:nowrap">#'.$q->id.'</td>'
                .'</tr>';
        }

        return '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'
            .'<thead><tr>'
            .'<th style="text-align:left;padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.4)">#</th>'
            .'<th style="text-align:left;padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.4)">题型</th>'
            .'<th style="text-align:left;padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.4)">题干</th>'
            .'<th style="text-align:left;padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.4)">题目 ID</th>'
            .'</tr></thead><tbody>'.$rows.'</tbody></table></div>';
    }
}
