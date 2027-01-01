<?php

namespace App\Filament\Resources\KnowledgePoints\Schemas;

use App\Filament\Support\Options;
use App\Models\Chapter;
use App\Models\KnowledgePoint;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class KnowledgePointForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('知识点信息')
                    ->schema([
                        Select::make('exam_id')
                            ->label('所属考试')
                            ->relationship('exam', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->afterStateUpdated(fn (Set $set) => $set('chapter_id', null)),
                        Select::make('chapter_id')
                            ->label('所属章节')
                            ->searchable()
                            ->required()
                            ->options(function (Get $get, ?KnowledgePoint $record): array {
                                $examId = $get('exam_id') ?? $record?->exam_id;
                                if (blank($examId)) {
                                    return [];
                                }

                                return Chapter::query()
                                    ->where('exam_id', $examId)
                                    ->orderBy('position')
                                    ->orderBy('id')
                                    ->pluck('name', 'id')
                                    ->all();
                            }),
                        TextInput::make('name')
                            ->label('知识点名称')
                            ->required()
                            ->maxLength(120),
                        Select::make('importance')
                            ->label('重要度')
                            ->options(Options::importanceLevels())
                            ->default(2)
                            ->required(),
                        TextInput::make('position')
                            ->label('排序号')
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->helperText('同一章节内数字越小越靠前'),
                        Textarea::make('summary')
                            ->label('一句话概要')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
