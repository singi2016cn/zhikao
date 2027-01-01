<?php

namespace App\Filament\Resources\Chapters\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ChapterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('章节信息')
                    ->schema([
                        Select::make('exam_id')
                            ->label('所属考试')
                            ->relationship('exam', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('name')
                            ->label('章节名称')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('position')
                            ->label('排序号')
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->helperText('数字越小越靠前；可与同级章节保持 10 的间隔'),
                        Textarea::make('description')
                            ->label('章节描述')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
