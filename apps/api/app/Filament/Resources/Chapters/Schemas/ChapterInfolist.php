<?php

namespace App\Filament\Resources\Chapters\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ChapterInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('章节信息')
                    ->schema([
                        TextEntry::make('id')->label('ID'),
                        TextEntry::make('exam.name')->label('所属考试'),
                        TextEntry::make('name')->label('章节名称'),
                        TextEntry::make('position')->label('排序号'),
                        TextEntry::make('kps_count')->label('知识点数')->state(fn ($record) => $record->kps()->count()),
                        TextEntry::make('questions_count')->label('题目数')->state(fn ($record) => $record->questions()->count()),
                        TextEntry::make('description')->label('描述')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
                        TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
