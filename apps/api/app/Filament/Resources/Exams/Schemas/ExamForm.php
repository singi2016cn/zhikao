<?php

namespace App\Filament\Resources\Exams\Schemas;

use App\Filament\Support\Options;
use App\Models\DirectoryItem;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ExamForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('基本信息')
                    ->schema([
                        TextInput::make('name')
                            ->label('考试名称')
                            ->required()
                            ->maxLength(120)
                            ->columnSpanFull(),
                        Select::make('category')
                            ->label('类别')
                            ->options(Options::EXAM_CATEGORIES)
                            ->default('职业资格考试')
                            ->required(),
                        Select::make('directory_item_id')
                            ->label('对应国家职业资格')
                            ->relationship(
                                'directoryItem',
                                'name',
                                fn (Builder $query) => $query->orderBy('sort'),
                            )
                            ->getOptionLabelFromRecordUsing(
                                fn (DirectoryItem $record) => '['.$record->track_label.' · '.$record->type_label.'] '.$record->name
                            )
                            ->searchable(['name'])
                            ->preload()
                            ->helperText('从《国家职业资格目录》中选择对应条目，前台首页「考试分类」会把它标记为已上线'),
                        TextInput::make('short_name')
                            ->label('简称')
                            ->maxLength(40)
                            ->placeholder('如：软考中级'),
                        TextInput::make('exam_date')
                            ->label('考试日期')
                            ->type('date')
                            ->helperText('可留空；格式 YYYY-MM-DD'),
                        TextInput::make('duration_min')
                            ->label('建议时长（分钟）')
                            ->numeric()
                            ->integer()
                            ->minValue(10)
                            ->default(120)
                            ->required(),
                        TextInput::make('pass_ratio')
                            ->label('及格线比例')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1)
                            ->step(0.05)
                            ->default(0.6)
                            ->required()
                            ->helperText('0.6 表示得分达到满分的 60% 即通过'),
                        Select::make('color')
                            ->label('主题色')
                            ->options(Options::EXAM_COLORS)
                            ->default('vermilion')
                            ->required(),
                        Select::make('source')
                            ->label('考纲来源')
                            ->options([
                                'builtin' => '内置',
                                'manual' => '手动创建',
                                'ai' => 'AI 生成',
                                'import' => '导入',
                            ])
                            ->default('manual')
                            ->required(),
                        Textarea::make('description')
                            ->label('简介')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
