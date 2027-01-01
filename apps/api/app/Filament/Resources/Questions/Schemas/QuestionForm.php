<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Filament\Support\Options;
use App\Models\Chapter;
use App\Models\KnowledgePoint;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class QuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('归属与题型')
                    ->schema([
                        Select::make('exam_id')
                            ->label('所属考试')
                            ->relationship('exam', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->afterStateUpdated(function (Set $set) {
                                $set('chapter_id', null);
                                $set('kp_ids', []);
                            }),
                        Select::make('chapter_id')
                            ->label('所属章节')
                            ->searchable()
                            ->options(fn (Get $get): array => filled($get('exam_id'))
                                ? Chapter::query()->where('exam_id', $get('exam_id'))->orderBy('position')->orderBy('id')->pluck('name', 'id')->all()
                                : [])
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('kp_ids', [])),
                        Select::make('type')
                            ->label('题型')
                            ->options(Options::TYPES)
                            ->required()
                            ->default('single')
                            ->live(),
                        Select::make('difficulty')
                            ->label('难度')
                            ->options(Options::DIFFICULTIES)
                            ->required()
                            ->default(2),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('题干与作答')
                    ->schema([
                        Textarea::make('stem')
                            ->label('题干')
                            ->required()
                            ->rows(4)
                            ->columnSpanFull(),
                        Repeater::make('options')
                            ->label('选项')
                            ->schema([
                                TextInput::make('key')
                                    ->label('代号')
                                    ->required()
                                    ->maxLength(4)
                                    ->placeholder('A'),
                                TextInput::make('text')
                                    ->label('选项内容')
                                    ->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->default(fn (Get $get): array => $get('type') === 'single'
                                ? [['key' => 'A', 'text' => ''], ['key' => 'B', 'text' => ''], ['key' => 'C', 'text' => ''], ['key' => 'D', 'text' => '']]
                                : [])
                            ->visible(fn (Get $get): bool => in_array($get('type'), ['single', 'multiple'], true))
                            ->addActionLabel('添加选项')
                            ->reorderable(false)
                            ->collapsible(false)
                            ->columnSpanFull(),
                        CheckboxList::make('answer')
                            ->label('正确答案')
                            ->options(function (Get $get): array {
                                if ($get('type') === 'judge') {
                                    return ['A' => 'A. 正确', 'B' => 'B. 错误'];
                                }

                                return collect($get('options') ?? [])
                                    ->filter(fn ($o) => is_array($o) && filled($o['key'] ?? null))
                                    ->mapWithKeys(function ($o) {
                                        $key = strtoupper(trim((string) $o['key']));

                                        return [$key => $key.'. '.($o['text'] ?? '')];
                                    })
                                    ->all();
                            })
                            ->required(fn (Get $get): bool => $get('type') !== 'short')
                            ->visible(fn (Get $get): bool => $get('type') !== 'short')
                            ->columns(4)
                            ->helperText(fn (Get $get): string => match ($get('type')) {
                                'single' => '单选题只勾选 1 项；若勾选多项，保存时仅保留第一项。',
                                'judge' => '判断题：A = 正确，B = 错误；保存时选项固定为「正确 / 错误」。',
                                'multiple' => '多选题请勾选全部正确选项（至少 2 项）。',
                                default => '',
                            })
                            ->columnSpanFull(),
                        Textarea::make('reference_answer')
                            ->label('参考答案')
                            ->rows(5)
                            ->visible(fn (Get $get): bool => $get('type') === 'short')
                            ->required(fn (Get $get): bool => $get('type') === 'short')
                            ->columnSpanFull(),
                        Textarea::make('explanation')
                            ->label('解析')
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                Section::make('知识点与来源')
                    ->schema([
                        Select::make('kp_ids')
                            ->label('关联知识点')
                            ->multiple()
                            ->searchable()
                            ->dehydrated(false)
                            ->options(function (Get $get): array {
                                if (blank($get('exam_id'))) {
                                    return [];
                                }

                                return KnowledgePoint::query()
                                    ->with('chapter:id,name')
                                    ->where('exam_id', $get('exam_id'))
                                    ->orderBy('chapter_id')
                                    ->orderBy('position')
                                    ->get()
                                    ->mapWithKeys(fn (KnowledgePoint $kp) => [
                                        $kp->id => '['.($kp->chapter?->name ?? '未分章').'] '.$kp->name,
                                    ])
                                    ->all();
                            })
                            ->helperText('先选择考试与章节，再勾选本题涉及的知识点。')
                            ->columnSpanFull(),
                        TextInput::make('year')
                            ->label('适用/真题年份')
                            ->numeric()
                            ->minValue(1990)
                            ->maxValue(2100)
                            ->placeholder('如 2027，可留空')
                            ->helperText('会计等按年份区分的考试可标注考纲年度或真题年份，组卷时按所选年份优先抽取。'),
                        Select::make('source')
                            ->label('来源')
                            ->options(Options::SOURCES)
                            ->default('manual')
                            ->required(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
