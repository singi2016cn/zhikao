<?php

namespace App\Filament\Resources\KnowledgePoints\Schemas;

use App\Filament\Support\Options;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class KnowledgePointInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('知识点信息')
                    ->schema([
                        TextEntry::make('exam.name')->label('所属考试'),
                        TextEntry::make('chapter.name')->label('所属章节'),
                        TextEntry::make('name')->label('名称'),
                        TextEntry::make('importance')
                            ->label('重要度')
                            ->badge()
                            ->formatStateUsing(fn ($state) => Options::label(Options::importanceLevels(), (int) $state))
                            ->color(fn ($state) => Options::importanceColor((int) $state)),
                        TextEntry::make('position')->label('排序号'),
                        TextEntry::make('questions_count')->label('关联题目数')->state(fn ($record) => $record->questions()->count()),
                        TextEntry::make('summary')->label('概要')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
                        TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
