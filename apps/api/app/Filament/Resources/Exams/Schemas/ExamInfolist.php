<?php

namespace App\Filament\Resources\Exams\Schemas;

use App\Filament\Support\Options;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExamInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('考试信息')
                    ->schema([
                        TextEntry::make('name')->label('名称'),
                        TextEntry::make('category')->label('类别')->badge()->color('gray'),
                        TextEntry::make('directoryItem.name')
                            ->label('对应国家职业资格')
                            ->placeholder('—')
                            ->formatStateUsing(fn ($record) => $record->directoryItem
                                ? '['.$record->directoryItem->track_label.' · '.$record->directoryItem->type_label.'] '.$record->directoryItem->name
                                : '—'),
                        TextEntry::make('short_name')->label('简称')->placeholder('—'),
                        TextEntry::make('exam_date')->label('考试日期')->placeholder('—'),
                        TextEntry::make('duration_min')->label('建议时长（分钟）'),
                        TextEntry::make('pass_ratio')->label('及格线比例')->formatStateUsing(fn ($state) => round((float) $state * 100).'%'),
                        TextEntry::make('color')->label('主题色')->formatStateUsing(fn ($state) => Options::label(Options::EXAM_COLORS, $state)),
                        TextEntry::make('source')->label('来源')->badge()->color('gray'),
                        TextEntry::make('description')->label('简介')->placeholder('—')->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                Section::make('统计')
                    ->schema([
                        TextEntry::make('chapters_count')->label('章节数')->state(fn ($record) => $record->chapters()->count()),
                        TextEntry::make('knowledge_points_count')->label('知识点数')->state(fn ($record) => $record->knowledgePoints()->count()),
                        TextEntry::make('questions_count')->label('题目数')->state(fn ($record) => $record->questions()->count()),
                        TextEntry::make('papers_count')->label('试卷数')->state(fn ($record) => $record->papers()->count()),
                        TextEntry::make('attempts_count')->label('作答次数')->state(fn ($record) => $record->attempts()->count()),
                        TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
            ]);
    }
}
