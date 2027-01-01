<?php

namespace App\Filament\Resources\DirectoryItems\Schemas;

use App\Models\DirectoryItem;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DirectoryItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('目录条目')
                    ->schema([
                        Select::make('track')
                            ->label('资格大类')
                            ->options(DirectoryItem::TRACKS)
                            ->required(),
                        TextInput::make('seq')
                            ->label('目录序号')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->helperText('《国家职业资格目录》中的序号，前台按此顺序展示'),
                        Select::make('qualification_type')
                            ->label('资格类别')
                            ->options(DirectoryItem::TYPES)
                            ->required(),
                        TextInput::make('name')
                            ->label('职业资格名称')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('department')
                            ->label('实施部门（单位）')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TagsInput::make('subitems')
                            ->label('子项 / 方向')
                            ->placeholder('输入后回车添加')
                            ->helperText('如医生资格下的「医师」「乡村医生」等；没有可留空')
                            ->columnSpanFull(),
                        Textarea::make('note')
                            ->label('备注')
                            ->rows(2)
                            ->helperText('如「拟依法调整为准入类职业资格」「2026 年新纳入」等说明；没有可留空')
                            ->columnSpanFull(),
                        TextInput::make('sort')
                            ->label('排序值')
                            ->numeric()
                            ->integer()
                            ->helperText('前台展示顺序，一般无需修改'),
                        TextInput::make('popularity')
                            ->label('热度排名')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->helperText('1 = 最热门；用于前台「按热门程度」排序与题库上线优先级，留空表示不参与排名'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
